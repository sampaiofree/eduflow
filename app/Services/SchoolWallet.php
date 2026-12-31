<?php

namespace App\Services;

use App\Models\Enrollment;
use App\Models\IssuedCertificate;
use App\Models\School;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SchoolWallet
{
    public function __construct(private PartnerPlatform $platform, private CreditLedger $ledger) {}

    public function available(int $school): Builder
    {
        return DB::table('school_credit_units')->where('school_id', $school)->where('state', 'available')
            ->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->orderByRaw('case when expires_at is null then 1 else 0 end')->orderBy('expires_at')
            ->orderByRaw('case when recovery_count > 0 then 0 else 1 end')->orderBy('id');
    }

    public function balance(int $school): int
    {
        return $this->available($school)->count() - $this->debts($school)->count();
    }

    public function reconcile(int $school): bool
    {
        return DB::transaction(function () use ($school): bool {
            School::lockForUpdate()->findOrFail($school);
            $this->expireLocked($school);
            $total = (int) DB::table('school_credit_entries')->where('school_id', $school)->sum('delta');
            $invalidLots = DB::table('school_credit_lots')->where('school_id', $school)->whereRaw('quantity <> (SELECT COUNT(*) FROM school_credit_units WHERE lot_id = school_credit_lots.id AND school_id = school_credit_lots.school_id)')->exists();
            $unused = DB::table('school_credit_units as c')->where('c.school_id', $school)->where('c.state', 'consumed')->whereNotExists(fn ($q) => $q->selectRaw('1')->from('school_credit_uses')->whereColumn('unit_id', 'c.id')->whereIn('outcome', ['consumed', 'retained']))->exists();

            return ! $invalidLots && ! $unused && $total === $this->balance($school);
        }, 3);
    }

    private function expireLocked(int $school): void
    {
        DB::table('school_credit_units')->where('school_id', $school)->where('state', 'available')->where('expires_at', '<=', now())->lockForUpdate()->chunkById(500, function ($units) use ($school): void {
            $ids = $units->pluck('id');
            DB::table('school_credit_units')->whereIn('id', $ids)->update(['state' => 'expired']);
            $this->entry($school, 'expire-'.$ids->first(), 'expire', -$ids->count(), ['units' => $ids]);
        });
    }

    private function debts(int $school): Builder
    {
        return DB::table('school_credit_units')->where('school_id', $school)->where('state', 'debt')->orderBy('id');
    }

    public function enroll(School $school): void
    {
        $this->authorizeAdmin();
        DB::transaction(function () use ($school): void {
            $school = $this->lock($school->id, false);
            if ($school->partner_since) {
                return;
            }
            if ($school->enrollmentWebhooks()->exists() || $school->logo_path || $school->certificate_template_front_path || $school->certificate_template_back_path || DB::table('school_licenses')->where('licensee_school_id', $school->id)->exists() || $school->courses()->exists()) {
                throw ValidationException::withMessages(['school' => 'Revise as integrações, a mídia, as licenças e os cursos anteriores antes de incluir esta escola no piloto.']);
            }
            $school->forceFill(['partner_since' => now()])->save();
            $this->platform->audit($school->id, 'partner_pilot', []);
        });
    }

    private function authorizeAdmin(): void
    {
        abort_unless(auth()->user()?->is_superadmin && app(SchoolCapabilities::class)->isOfficial(app(LicensingContext::class)->creditProducer()), 403);
    }

    private function lock(int $id, bool $pilot = true): School
    {
        $school = School::where('status', 'active')->lockForUpdate()->findOrFail($id);
        abort_unless((! $pilot || $school->partner_since) && app(SchoolCapabilities::class)->isLicensed($school), 403);

        return $school;
    }

    public function welcomeOffer(School $school): ?array
    {
        $user = auth()->user();
        $options = $this->platform->options();
        if ($options['welcome'] === 'off' || ! $user
            || ! $user->schools()->whereKey($school->id)->exists()
            || DB::table('school_credit_lots')->where('school_id', $school->id)->whereNotNull('document_key')->exists()) {
            return null;
        }

        return $options + ['pending' => WelcomeCreditContacts::pending($user, $school)];
    }

    public function welcome(School $school, #[\SensitiveParameter] string $document, bool $manual): void
    {
        abort_unless(app(LicensingContext::class)->school()->is($school), 403);
        [, $key] = app(LicenseActivation::class)->document($document);
        DB::transaction(function () use ($school, $key, $manual): void {
            $options = $this->platform->options(true);
            abort_unless($options['welcome'] === ($manual ? 'manual' : 'automatic'), 403);
            $user = User::lockForUpdate()->findOrFail(auth()->id());
            abort_unless($user->status === 'active' && $user->schools()->whereKey($school->id)->exists(), 403);
            $school = $this->lock($school->id);
            if (DB::table('school_credit_lots')->where('document_key', $key)->orWhere(fn (Builder $q) => $q->where('school_id', $school->id)->whereNotNull('document_key'))->exists()) {
                throw ValidationException::withMessages(['document' => 'Benefício já utilizado.']);
            }
            WelcomeCreditContacts::reserve($user, $school);
            $this->grant($school->id, (int) $options['quantity'], $options['validity'], 'welcome-'.$school->id, 'Boas-vindas', $key);
        }, 3);
    }

    public function adjust(int $school, int $quantity, ?int $days, string $command, string $reason, ?int $expected = null): void
    {
        $this->authorizeAdmin();
        validator(compact('quantity', 'days', 'command', 'reason'), ['quantity' => 'required|integer|between:-10000,10000|not_in:0', 'days' => 'nullable|integer|between:1,3650', 'command' => 'required|uuid', 'reason' => 'required|string|max:255'])->validate();
        DB::transaction(function () use ($school, $quantity, $days, $command, $reason, $expected): void {
            $this->lock($school);
            $previous = DB::table('school_credit_entries')->where('operation', $command)->first();
            if ($previous) {
                abort_unless((int) $previous->school_id === $school && (int) $previous->delta === $quantity && json_decode($previous->details, true)['days'] === $days, 409);

                return;
            }
            $this->checkBalance($school, $expected);
            if ($quantity > 0) {
                $this->grant($school, $quantity, $days, $command, $reason);

                return;
            }
            $units = $this->available($school)->limit(-$quantity)->lockForUpdate()->pluck('id');
            if ($expected === null || $units->count() !== -$quantity) {
                throw ValidationException::withMessages(['quantity' => 'Confira o saldo disponível e a quantidade de créditos a remover.']);
            }
            DB::table('school_credit_units')->whereIn('id', $units)->update(['state' => 'removed']);
            $this->entry($school, $command, 'remove', $quantity, compact('units', 'reason', 'days'));
        }, 3);
    }

    private function checkBalance(int $school, ?int $expected): void
    {
        if ($expected !== null && $expected !== $this->balance($school)) {
            throw ValidationException::withMessages(['balance' => 'O saldo mudou. Selecione a escola novamente e confira o saldo antes de confirmar.']);
        }
    }

    public function grantPurchase(School $target, int $itemId): void
    {
        DB::transaction(function () use ($target, $itemId): void {
            $this->lock($target->id);
            $item = DB::table('licensing_order_items as i')->join('licensing_orders as o', 'o.id', '=', 'i.order_id')
                ->where('o.source', 'paid')->where('o.target_school_id', $target->id)->whereNotNull('o.verified_at')
                ->where('o.producer_school_id', app(SchoolCapabilities::class)->officialSchoolId())
                ->where('i.id', $itemId)->where('i.state', 'approved')->whereNull('i.granted_at')->lockForUpdate()->first(['i.*']);
            if (! $item) {
                return;
            }
            $snapshot = json_decode($item->snapshot, true, flags: JSON_THROW_ON_ERROR);
            if (! isset($snapshot['partner_policy']) || $snapshot['is_free'] || $snapshot['quantity'] !== (int) $item->quantity) {
                throw ValidationException::withMessages(['package' => 'Pacote incompatível com a escola.']);
            }
            $this->grant($target->id, $item->quantity, $snapshot['validity_days'], 'purchase-'.$itemId, 'Compra', policy: $snapshot['partner_policy'], item: $itemId, bonus: $snapshot['bonus_credits'] ?? 0);
            DB::table('licensing_order_items')->where('id', $itemId)->update(['state' => 'granted', 'granted_at' => now()]);
        }, 3);
    }

    private function grant(int $school, int $quantity, ?int $days, string $command, string $reason, ?string $key = null, ?array $policy = null, ?int $item = null, int $bonus = 0): void
    {
        $policy ??= $this->platform->options()['policy'];
        $expires = $days ? $this->ledger->deadline(now(), $days, $policy['timezone']) : null;
        $lot = DB::table('school_credit_lots')->insertGetId(['school_id' => $school, 'quantity' => $quantity, 'command_id' => $command, 'order_item_id' => $item, 'document_key' => $key, 'policy' => json_encode($policy, JSON_THROW_ON_ERROR), 'created_at' => now()]);
        for ($i = 0; $i < $quantity; $i += 500) {
            DB::table('school_credit_units')->insert(array_fill(0, min(500, $quantity - $i), ['school_id' => $school, 'lot_id' => $lot, 'state' => 'available', 'expires_at' => $expires]));
        }
        $details = compact('lot', 'reason', 'days');
        if ($bonus > 0) {
            $details['bonus_credits'] = $bonus;
        }
        $this->entry($school, $command, $key ? 'welcome' : 'grant', $quantity, $details);
        $this->offset($school);
    }

    private function offset(int $school): void
    {
        foreach ($this->debts($school)->lockForUpdate()->get() as $debt) {
            $unit = $this->available($school)->lockForUpdate()->first();
            if (! $unit) {
                break;
            }
            DB::table('school_credit_units')->where('id', $unit->id)->update(['state' => 'offset', 'offset_id' => $debt->id]);
            DB::table('school_credit_units')->where('id', $debt->id)->update(['state' => 'settled']);
            $this->entry($school, 'offset-'.$unit->id.'-'.$debt->id, 'offset', 0, ['unit' => $unit->id, 'debt' => $debt->id]);
        }
    }

    public function reverse(int $school, int $lot, string $reason, ?int $expected = null): void
    {
        $this->authorizeAdmin();
        $this->reverseLot($school, $lot, $reason, expected: $expected);
    }

    public function refundPurchase(int $itemId): bool
    {
        $lot = DB::table('school_credit_lots')->where('order_item_id', $itemId)->first();
        if (! $lot) {
            return false;
        }

        return DB::transaction(function () use ($lot, $itemId): bool {
            School::lockForUpdate()->findOrFail($lot->school_id);
            $item = DB::table('licensing_order_items')->lockForUpdate()->find($itemId);
            if ($item->state === 'reversal_pending') {
                $this->reverseLot($lot->school_id, $lot->id, 'Estorno do pagamento', true);
                DB::table('licensing_order_items')->where('id', $itemId)->update(['state' => 'reversed']);
            }

            return true;
        }, 3);
    }

    private function reverseLot(int $school, int $lot, string $reason, bool $refund = false, ?int $expected = null): void
    {
        validator(compact('reason'), ['reason' => 'required|string|max:255'])->validate();
        DB::transaction(function () use ($school, $lot, $reason, $refund, $expected): void {
            if (! $refund) {
                $this->lock($school);
            }
            $record = DB::table('school_credit_lots')->where('school_id', $school)->lockForUpdate()->find($lot);
            abort_unless($record, 404);
            if ($record->reversed_at) {
                return;
            }
            $this->checkBalance($school, $expected);
            $this->expireLocked($school);
            $before = $this->balance($school);
            foreach (DB::table('school_credit_units')->where('lot_id', $lot)->lockForUpdate()->get() as $unit) {
                if ($unit->state === 'offset') {
                    DB::table('school_credit_units')->where('id', $unit->offset_id)->update(['state' => 'debt']);
                }
                DB::table('school_credit_units')->where('id', $unit->id)->update(['state' => $unit->state === 'consumed' ? 'debt' : 'reversed', 'offset_id' => null]);
            }
            DB::table('school_credit_lots')->where('id', $lot)->update(['reversed_at' => now()]);
            $this->offset($school);
            $this->entry($school, 'reverse-'.$lot, 'reverse', $this->balance($school) - $before, compact('lot', 'reason'));
        }, 3);
    }

    public function blocked(Collection $licenses, bool $import = false): bool
    {
        return $licenses->contains(fn ($license): bool => $license->state !== 'active' || $license->restriction === 'commercial' || $license->offer->catalog_status === 'commercial' || ($import && ($license->restriction || $license->offer->catalog_status !== 'available')));
    }

    public function consume(Enrollment $enrollment, Collection $licenses): void
    {
        $school = $enrollment->school_id;
        $this->lock($school);
        if (DB::table('school_credit_uses')->where('enrollment_id', $enrollment->id)->exists()) {
            return;
        }
        $licenses->load('offer');
        if ($licenses->isEmpty() || $this->blocked($licenses)) {
            throw ValidationException::withMessages(['plan_id' => 'Vendas indisponíveis por bloqueio comercial da origem.']);
        }
        $units = $this->available($school)->limit($licenses->count())->lockForUpdate()->get();
        $missing = $licenses->count() - $units->count();
        if ($missing > 0 || $this->debts($school)->exists()) {
            throw ValidationException::withMessages(['plan_id' => 'Créditos insuficientes. Adicione '.($missing + $this->debts($school)->count()).' crédito(s) para liberar o acesso.']);
        }
        $lots = DB::table('school_credit_lots')->whereIn('id', $units->pluck('lot_id'))->get()->keyBy('id');
        foreach ($licenses->values() as $index => $license) {
            $unit = $units[$index];
            $policy = json_decode($lots[$unit->lot_id]->policy, true);
            DB::table('school_credit_uses')->insert(['license_id' => $license->id, 'enrollment_id' => $enrollment->id, 'unit_id' => $unit->id, 'deadline' => $this->ledger->deadline(now(), $policy['days'], $policy['timezone'])]);
        }
        DB::table('school_credit_units')->whereIn('id', $units->pluck('id'))->update(['state' => 'consumed']);
        $this->entry($school, 'consume-'.$enrollment->id, 'consume', -$units->count(), ['enrollment' => $enrollment->id, 'units' => $units->pluck('id')]);
    }

    public function recovery(Enrollment $enrollment, bool $apply = false): array
    {
        $school = $enrollment->school_id;
        if ($apply) {
            School::lockForUpdate()->findOrFail($school);
        }
        $issued = IssuedCertificate::where('enrollment_id', $enrollment->id)->finalized()->exists();
        $results = [];
        $uses = DB::table('school_credit_uses as u')->join('school_credit_units as c', 'u.unit_id', '=', 'c.id')->join('school_credit_lots as l', 'c.lot_id', '=', 'l.id')
            ->where('u.enrollment_id', $enrollment->id)->where('c.school_id', $school)->orderBy('u.id')->get(['u.*', 'c.state', 'c.recovery_count', 'c.expires_at', 'l.policy', 'l.document_key']);
        foreach ($uses as $use) {
            $policy = json_decode($use->policy, true);
            $reason = match (true) {
                $use->outcome !== 'consumed' => 'Uso já encerrado',
                $use->document_key !== null && ! $policy['free'] => 'Crédito gratuito de uso único',
                ! $policy['enabled'] => 'Política do pacote',
                now()->gte(Carbon::parse($use->deadline, 'UTC')) => 'Prazo encerrado',
                $use->recovery_count >= $policy['limit'] => 'Limite de recuperação atingido',
                $policy['block_certificate'] && $issued => 'Certificado emitido',
                default => null,
            };
            $outcome = $reason ? 'retained' : 'recovered';
            $results[] = ['license_id' => $use->license_id, 'outcome' => $outcome, 'eligible' => ! $reason, 'reason' => $reason ?? 'Recuperável'];
            if (! $apply || $use->outcome !== 'consumed') {
                continue;
            }
            DB::table('school_credit_uses')->where('id', $use->id)->update(['outcome' => $outcome]);
            if ($reason) {
                continue;
            }
            $before = $this->balance($school);
            $unit = DB::table('school_credit_units')->where('id', $use->unit_id);
            if ($use->state === 'consumed') {
                $expires = $use->expires_at ? Carbon::parse($use->expires_at, 'UTC')->max($this->ledger->deadline(now(), 7, $policy['timezone'])) : null;
                $unit->update(['state' => 'available', 'recovery_count' => $use->recovery_count + 1, 'expires_at' => $expires]);
            } else {
                DB::table('school_credit_units')->where('offset_id', $use->unit_id)->update(['offset_id' => null, 'state' => 'available']);
                $unit->update(['state' => 'reversed']);
            }
            $this->offset($school);
            $this->entry($school, 'recover-'.$use->id, 'recover', $this->balance($school) - $before, ['unit' => $use->unit_id, 'enrollment' => $enrollment->id]);
        }

        return $results;
    }

    private function entry(int $school, string $operation, string $kind, int $delta, array $details): void
    {
        DB::table('school_credit_entries')->insert(['school_id' => $school, 'actor_id' => auth()->id(), 'operation' => $operation, 'kind' => $kind, 'delta' => $delta, 'details' => json_encode($details, JSON_THROW_ON_ERROR), 'created_at' => now()]);
    }
}
