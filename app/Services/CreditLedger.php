<?php

namespace App\Services;

use App\Models\Enrollment;
use App\Models\IssuedCertificate;
use App\Models\School;
use App\Models\SchoolLicense;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use stdClass;

class CreditLedger
{
    public function __construct(private LicenseBalance $balance) {}

    public function deadline(Carbon $moment, int $days, string $timezone = 'America/Sao_Paulo'): Carbon
    {
        return $moment->copy()->setTimezone($timezone)->startOfDay()->addDays($days + 1)->utc();
    }

    public function grant(SchoolLicense $license, int $itemId): int
    {
        return DB::transaction(function () use ($license, $itemId): int {
            $current = SchoolLicense::lockForUpdate()->findOrFail($license->id);
            $item = DB::table('licensing_order_items')->where('offer_id', $current->offer_id)->lockForUpdate()->find($itemId);
            $order = $item ? DB::table('licensing_orders')->find($item->order_id) : null;
            abort_unless($order && (int) $order->target_school_id === $current->licensee_school_id && (int) $order->producer_school_id === $current->producer_school_id, 403);
            $existing = DB::table('license_credit_lots')->where('order_item_id', $itemId)->first();
            if ($existing) {
                abort_unless((int) $existing->license_id === $current->id, 409);

                return $existing->id;
            }
            abort_unless($current->state === 'active' && $item->state === 'approved' && $item->quantity > 0 && $item->quantity <= 10000, 422);
            $snapshot = json_decode($item->snapshot, true, flags: JSON_THROW_ON_ERROR);
            $now = now()->utc();
            $policy = $snapshot['recovery_policy'];
            $expiry = isset($snapshot['validity_days']) ? $this->deadline($now, (int) $snapshot['validity_days'], $policy['timezone']) : null;
            $lot = DB::table('license_credit_lots')->insertGetId(['license_id' => $current->id, 'order_item_id' => $itemId, 'initial_quantity' => $item->quantity, 'activated_at' => $now, 'initial_expires_at' => $expiry, 'policy_snapshot' => json_encode($policy, JSON_THROW_ON_ERROR), 'is_free' => $snapshot['is_free']]);
            for ($offset = 0; $offset < $item->quantity; $offset += 500) {
                $rows = [];
                for ($ordinal = $offset + 1; $ordinal <= min($offset + 500, $item->quantity); $ordinal++) {
                    $rows[] = ['license_id' => $current->id, 'lot_id' => $lot, 'ordinal' => $ordinal, 'state' => 'available', 'expires_at' => $expiry];
                }
                DB::table('license_credit_units')->insert($rows);
            }
            $this->entry($current->id, $lot, 'grant-'.$itemId, 'grant', (int) $item->quantity);
            DB::table('licensing_order_items')->where('id', $itemId)->update(['state' => 'granted', 'granted_at' => $now]);
            $this->compensate($current);

            return $lot;
        }, 3);
    }

    /** @return Collection<int, SchoolLicense> */
    public function lockEnrollmentLicenses(Enrollment $enrollment): Collection
    {
        return SchoolLicense::where('licensee_school_id', $enrollment->school_id)->whereIn('id', DB::table('course_licenses')->where('course_id', $enrollment->course_id)->select('school_license_id'))->orderBy('id')->lockForUpdate()->get();
    }

    public function consume(Enrollment $enrollment): void
    {
        DB::transaction(function () use ($enrollment): void {
            $licenses = $this->lockEnrollmentLicenses($enrollment);
            if (School::whereKey($enrollment->school_id)->whereNotNull('partner_since')->exists()) {
                app(SchoolWallet::class)->consume($enrollment, $licenses);

                return;
            }
            $units = [];
            foreach ($licenses as $license) {
                if (DB::table('license_credit_uses')->where('enrollment_id', $enrollment->id)->where('license_id', $license->id)->exists()) {
                    continue;
                }
                $unit = $license->state === 'active' && $this->balance->debt($license) === 0 ? $this->balance->next($license)->lockForUpdate()->first() : null;
                if (! $unit) {
                    throw ValidationException::withMessages(['plan_id' => 'Sem crédito disponível de '.$license->offer->headline.' para esta matrícula.']);
                }
                $units[] = [$license, $unit];
            }
            foreach ($units as [$license, $unit]) {
                $lot = DB::table('license_credit_lots')->find($unit->lot_id);
                $policy = json_decode($lot->policy_snapshot, true, flags: JSON_THROW_ON_ERROR);
                $now = now()->utc();
                $use = DB::table('license_credit_uses')->insertGetId(['school_id' => $enrollment->school_id, 'enrollment_id' => $enrollment->id, 'license_id' => $license->id, 'unit_id' => $unit->id, 'consumed_at' => $now, 'recovery_deadline' => $this->deadline($now, $policy['days'], $policy['timezone']), 'outcome' => 'consumed']);
                $changed = DB::table('license_credit_units')->where('id', $unit->id)->where('state', 'available')->update(['state' => 'consumed', 'current_use_id' => $use]);
                abort_unless($changed === 1, 409);
                $this->entry($license->id, $unit->lot_id, 'consume-'.$use, 'consume', -1, $unit->id, $enrollment->id);
            }
        }, 3);
    }

    public function recoveryPreview(Enrollment $enrollment): array
    {
        if (DB::table('school_credit_uses')->where('enrollment_id', $enrollment->id)->exists()) {
            return app(SchoolWallet::class)->recovery($enrollment);
        }
        $issued = IssuedCertificate::where('enrollment_id', $enrollment->id)->finalized()->exists();

        return DB::table('license_credit_uses')->where('enrollment_id', $enrollment->id)->orderBy('license_id')->get()->map(function (stdClass $use) use ($issued): array {
            $unit = DB::table('license_credit_units')->find($use->unit_id);
            $lot = DB::table('license_credit_lots')->find($unit->lot_id);
            $policy = json_decode($lot->policy_snapshot, true, flags: JSON_THROW_ON_ERROR);
            $reason = $this->recoveryReason($use, $unit, $lot, $policy, $issued);

            $expires = $unit->expires_at ? Carbon::parse($unit->expires_at, 'UTC')->max($this->deadline(now(), 7, $policy['timezone'])) : null;
            if ($reason === null && $unit->state === 'reversed') {
                $reason = 'Compensação do estorno elegível';
            }

            return ['license_id' => $use->license_id, 'eligible' => $reason === null || $reason === 'Compensação do estorno elegível', 'reason' => $reason ?? ($expires ? 'Recuperável até '.$expires->copy()->setTimezone($policy['timezone'])->subSecond()->format('d/m/Y') : 'Recuperável sem vencimento')];
        })->all();
    }

    private function recoveryReason(stdClass $use, stdClass $unit, stdClass $lot, array $policy, bool $issued): ?string
    {
        return match (true) {
            $use->outcome !== 'consumed' || (int) $unit->current_use_id !== (int) $use->id => 'Uso já encerrado',
            $lot->is_free && ! $policy['free'] => 'Crédito gratuito de uso único',
            ! $policy['enabled'] => 'Política do pacote',
            now()->gte(Carbon::parse($use->recovery_deadline, 'UTC')) => 'Prazo encerrado',
            $unit->recovery_count >= $policy['limit'] => 'Limite de recuperação atingido',
            $policy['block_certificate'] && $issued => 'Certificado emitido',
            default => null,
        };
    }

    public function recover(Enrollment $enrollment): array
    {
        return DB::transaction(function () use ($enrollment): array {
            if (DB::table('school_credit_uses')->where('enrollment_id', $enrollment->id)->exists()) {
                return app(SchoolWallet::class)->recovery($enrollment, true);
            }
            $licenses = $this->lockEnrollmentLicenses($enrollment)->keyBy('id');
            $issued = IssuedCertificate::where('enrollment_id', $enrollment->id)->finalized()->exists();
            $results = [];
            foreach (DB::table('license_credit_uses')->where('enrollment_id', $enrollment->id)->orderBy('license_id')->lockForUpdate()->get() as $use) {
                if ($use->outcome !== 'consumed') {
                    $results[] = ['license_id' => $use->license_id, 'outcome' => $use->outcome, 'reason' => $use->reason];

                    continue;
                }
                $license = $licenses->get($use->license_id);
                $unit = DB::table('license_credit_units')->lockForUpdate()->find($use->unit_id);
                $lot = DB::table('license_credit_lots')->find($unit->lot_id);
                $policy = json_decode($lot->policy_snapshot, true, flags: JSON_THROW_ON_ERROR);
                $reason = $this->recoveryReason($use, $unit, $lot, $policy, $issued);
                if ($reason === null) {
                    if ($unit->state === 'reversed') {
                        $this->cancelDebt($license, $unit, $use);
                    } else {
                        $expires = $unit->expires_at ? Carbon::parse($unit->expires_at, 'UTC') : null;
                        $minimum = $this->deadline(now(), 7, $policy['timezone']);
                        $frozen = null;
                        if ($license->state === 'suspended' && $expires) {
                            $frozen = max((int) $license->suspended_at->diffInSeconds($expires, false), (int) now()->diffInSeconds($minimum, false));
                        }
                        DB::table('license_credit_units')->where('id', $unit->id)->update(['state' => 'available', 'current_use_id' => null, 'recovery_count' => $unit->recovery_count + 1, 'expires_at' => $expires?->max($minimum), 'frozen_seconds' => $frozen]);
                        $this->entry($license->id, $unit->lot_id, 'recover-'.$use->id, 'recover', 1, $unit->id, $enrollment->id);
                        $this->compensate($license);
                    }
                }
                $outcome = $reason === null ? 'recovered' : 'retained';
                DB::table('license_credit_uses')->where('id', $use->id)->update(['outcome' => $outcome, 'recovered_at' => $reason === null ? now() : null, 'reason' => $reason]);
                $results[] = ['license_id' => $license->id, 'outcome' => $outcome, 'reason' => $reason];
            }

            return $results;
        }, 3);
    }

    public function expire(SchoolLicense $license): void
    {
        DB::transaction(function () use ($license): void {
            $current = SchoolLicense::lockForUpdate()->findOrFail($license->id);
            $this->expireLocked($current);
        }, 3);
    }

    private function expireLocked(SchoolLicense $license): void
    {
        if ($license->state !== 'active') {
            return;
        }
        DB::table('license_credit_units')->where('license_id', $license->id)->where('state', 'available')->whereNotNull('expires_at')->where('expires_at', '<=', now())->lockForUpdate()->chunkById(500, function (Collection $units) use ($license): void {
            foreach ($units as $unit) {
                DB::table('license_credit_units')->where('id', $unit->id)->update(['state' => 'expired']);
                $this->entry($license->id, $unit->lot_id, 'expire-'.$unit->id.'-'.$unit->recovery_count, 'expire', -1, $unit->id);
            }
        });
    }

    public function reverse(int $itemId): void
    {
        DB::transaction(function () use ($itemId): void {
            if (app(SchoolWallet::class)->refundPurchase($itemId)) {
                return;
            }
            $lot = DB::table('license_credit_lots')->where('order_item_id', $itemId)->first();
            if (! $lot || $lot->reversed_at) {
                return;
            }
            $license = SchoolLicense::lockForUpdate()->findOrFail($lot->license_id);
            $lot = DB::table('license_credit_lots')->lockForUpdate()->find($lot->id);
            if ($lot->reversed_at) {
                return;
            }
            $this->expireLocked($license);
            DB::table('license_credit_units')->where('lot_id', $lot->id)->lockForUpdate()->chunkById(500, function (Collection $units) use ($license, $lot): void {
                foreach ($units as $unit) {
                    $delta = 0;
                    if ($unit->state === 'available' || $unit->state === 'consumed') {
                        $delta = -1;
                        if ($unit->state === 'consumed') {
                            DB::table('license_credit_debts')->insert(['license_id' => $license->id, 'reversed_unit_id' => $unit->id, 'created_at' => now(), 'resolution' => 'open']);
                        }
                    } elseif ($unit->state === 'offset') {
                        $delta = -DB::table('license_credit_debts')->where('offset_unit_id', $unit->id)->where('resolution', 'offset')->update(['resolution' => 'open', 'offset_unit_id' => null, 'settled_at' => null]);
                    }
                    DB::table('license_credit_units')->where('id', $unit->id)->update(['state' => 'reversed', 'frozen_seconds' => null]);
                    $this->entry($license->id, $lot->id, 'reverse-'.$unit->id, 'reverse', $delta, $unit->id);
                }
            });
            DB::table('license_credit_lots')->where('id', $lot->id)->update(['reversed_at' => now()]);
            DB::table('licensing_order_items')->where('id', $itemId)->update(['state' => 'reversed', 'reversed_at' => now()]);
            $this->compensate($license);
        }, 3);
    }

    private function compensate(SchoolLicense $license): void
    {
        if ($license->state !== 'active') {
            return;
        }
        foreach (DB::table('license_credit_debts')->where('license_id', $license->id)->where('resolution', 'open')->orderBy('id')->lockForUpdate()->get() as $debt) {
            $unit = $this->balance->next($license)->lockForUpdate()->first();
            if (! $unit) {
                break;
            }
            DB::table('license_credit_units')->where('id', $unit->id)->update(['state' => 'offset']);
            DB::table('license_credit_debts')->where('id', $debt->id)->update(['resolution' => 'offset', 'offset_unit_id' => $unit->id, 'settled_at' => now()]);
            $this->entry($license->id, $unit->lot_id, 'offset-'.$debt->id.'-'.$unit->id, 'offset', 0, $unit->id);
        }
    }

    private function cancelDebt(SchoolLicense $license, stdClass $unit, stdClass $use): void
    {
        $debt = DB::table('license_credit_debts')->where('reversed_unit_id', $unit->id)->lockForUpdate()->first();
        if (! $debt || $debt->resolution === 'cancelled') {
            return;
        }
        $delta = 1;
        if ($debt->resolution === 'offset') {
            $offset = DB::table('license_credit_units')->lockForUpdate()->find($debt->offset_unit_id);
            $valid = ! $offset->expires_at || Carbon::parse($offset->expires_at, 'UTC')->gt(now());
            $delta = $valid ? 1 : 0;
            DB::table('license_credit_units')->where('id', $offset->id)->update(['state' => $valid ? 'available' : 'expired']);
        }
        DB::table('license_credit_debts')->where('id', $debt->id)->update(['resolution' => 'cancelled', 'settled_at' => now()]);
        $this->entry($license->id, $unit->lot_id, 'cancel-debt-'.$debt->id, 'cancel_debt', $delta, $unit->id, $use->enrollment_id);
        $this->compensate($license);
    }

    public function suspend(SchoolLicense $license, string $reason): void
    {
        Gate::authorize('supervise', $license);
        if (trim($reason) === '' || mb_strlen($reason) > 500) {
            throw ValidationException::withMessages(['reason' => 'Informe o motivo da suspensão.']);
        }
        DB::transaction(function () use ($license, $reason): void {
            $current = SchoolLicense::lockForUpdate()->findOrFail($license->id);
            Gate::authorize('supervise', $current);
            if ($current->state === 'suspended') {
                return;
            }
            $this->expireLocked($current);
            $now = now()->utc();
            DB::table('license_credit_units')->where('license_id', $current->id)->where('state', 'available')->whereNotNull('expires_at')->lockForUpdate()->chunkById(500, function (Collection $units) use ($now): void {
                foreach ($units as $unit) {
                    DB::table('license_credit_units')->where('id', $unit->id)->update(['frozen_seconds' => max(0, (int) $now->diffInSeconds(Carbon::parse($unit->expires_at, 'UTC'), false))]);
                }
            });
            $current->forceFill(['state' => 'suspended', 'suspended_at' => $now, 'suspension_reason' => $reason])->save();
            $this->audit($current, 'suspended', $reason);
        }, 3);
    }

    public function reactivate(SchoolLicense $license): void
    {
        Gate::authorize('supervise', $license);
        DB::transaction(function () use ($license): void {
            $current = SchoolLicense::lockForUpdate()->findOrFail($license->id);
            Gate::authorize('supervise', $current);
            if ($current->state === 'active') {
                return;
            }
            $now = now()->utc();
            DB::table('license_credit_units')->where('license_id', $current->id)->where('state', 'available')->whereNotNull('frozen_seconds')->lockForUpdate()->chunkById(500, function (Collection $units) use ($now): void {
                foreach ($units as $unit) {
                    DB::table('license_credit_units')->where('id', $unit->id)->update(['expires_at' => $now->copy()->addSeconds($unit->frozen_seconds), 'frozen_seconds' => null]);
                }
            });
            $current->forceFill(['state' => 'active', 'suspended_at' => null, 'suspension_reason' => null])->save();
            $this->compensate($current);
            $this->audit($current, 'reactivated', null);
        }, 3);
    }

    private function audit(SchoolLicense $license, string $action, ?string $reason): void
    {
        DB::table('licensing_audits')->insert(['license_id' => $license->id, 'scope_school_id' => $license->producer_school_id, 'actor_id' => auth()->id(), 'action' => $action, 'reason' => $reason, 'moment' => now()]);
    }

    private function entry(int $license, int $lot, string $operation, string $kind, int $delta, ?int $unit = null, ?int $enrollment = null): void
    {
        DB::table('license_credit_entries')->insert(['license_id' => $license, 'lot_id' => $lot, 'unit_id' => $unit, 'enrollment_id' => $enrollment, 'operation_key' => $operation, 'kind' => $kind, 'delta' => $delta, 'occurred_at' => now()->utc(), 'actor_id' => auth()->id()]);
    }
}
