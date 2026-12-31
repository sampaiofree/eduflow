<?php

namespace App\Services;

use App\Jobs\SendLicensingClaim;
use App\Models\LicensingOffer;
use App\Models\LicensingPackage;
use App\Models\School;
use App\Models\SchoolLicense;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;
use stdClass;

class LicenseActivation
{
    public function __construct(private CreditLedger $ledger, private LicensingOfferWriter $offers) {}

    public function contact(array $input, bool $free = false): array
    {
        $data = Validator::make($input, ['name' => 'required|string|max:255', 'email' => 'required|email:rfc|max:255', 'phone' => ($free ? 'required' : 'nullable').'|string|max:40', 'document' => ($free ? 'required' : 'nullable').'|string|max:20'])->validate();
        $data['email'] = Str::lower(trim($data['email']));
        if (filled($data['phone'] ?? null)) {
            try {
                $data['phone'] = app(CourseAccess::class)->whatsapp($data['phone']);
            } catch (ValidationException $exception) {
                if ($free) {
                    throw $exception;
                }
                unset($data['phone']);
            }
        }
        if ($free) {
            [$data['document_kind'], $data['document_key']] = $this->document($data['document']);
        }
        unset($data['document']);

        return $data;
    }

    public function document(#[SensitiveParameter] string $document): array
    {
        $digits = preg_replace('/[.\/-]/', '', trim($document));
        $length = strlen($digits);
        $invalid = fn () => ValidationException::withMessages(['document' => 'Informe um CPF ou CNPJ válido.']);
        if (! preg_match('/\A(?:[0-9]{11}|[0-9]{14})\z/', $digits) || count(array_unique(str_split($digits))) === 1) {
            throw $invalid();
        }
        for ($position = $length - 2; $position < $length; $position++) {
            $sum = 0;
            for ($index = 0; $index < $position; $index++) {
                $weight = $length === 11 ? $position + 1 - $index : (($position - 1 - $index) % 8) + 2;
                $sum += (int) $digits[$index] * $weight;
            }
            $check = $length === 11 ? ($sum * 10 % 11) % 10 : ($sum % 11 < 2 ? 0 : 11 - $sum % 11);
            if ($check !== (int) $digits[$position]) {
                throw $invalid();
            }
        }
        $kind = $length === 11 ? 'cpf' : 'cnpj';

        return [$kind, hash_hmac('sha256', 'licensing-document-v1:'.$kind.':'.$digits, config('eduflow.licensing.document_key') ?: config('app.key'))];
    }

    public function requestFree(LicensingOffer $offer, int $packageId, #[SensitiveParameter] array $input): void
    {
        $contact = $this->contact($input, true);
        abort_unless(app(LicensingSettings::class)->allowsBuyer($contact['email']), 403, 'O resgate está reservado aos participantes do piloto.');
        DB::transaction(function () use ($offer, $packageId, $contact): void {
            $school = School::lockForUpdate()->findOrFail($offer->producer_school_id);
            $current = $this->offers->publicOffer($school->slug, $offer->sourceCourse->slug);
            $package = $current->packages()->where('is_free', true)->where('enabled', true)->whereNotNull('published_at')->lockForUpdate()->findOrFail($packageId);
            if (DB::table('licensing_free_redemptions')->where('offer_id', $offer->id)->where('document_kind', $contact['document_kind'])->where('document_key', $contact['document_key'])->exists()) {
                return;
            }
            $order = DB::table('licensing_orders')->insertGetId(['producer_school_id' => $school->id, 'integration_account_key' => 'free', 'transaction_key' => (string) Str::ulid(), 'source' => 'free', 'buyer_contact' => $this->encrypt($contact), 'claim_state' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
            $this->addItem($order, 'free', $package);
            SendLicensingClaim::dispatch($order)->afterCommit();
        }, 3);
    }

    public function paidPackageAvailable(LicensingPackage $package): bool
    {
        if ($package->global_credits) {
            $producer = $package->offer->producer;

            return $package->enabled && $package->published_at && filled($package->checkout_url)
                && app(SchoolCapabilities::class)->isOfficial($producer) && ! in_array(false, $this->offers->globalChecks($producer), true)
                && $this->offers->globalMappings($producer, [$package->id])->isNotEmpty();
        }

        return $package->enabled && $package->published_at && $this->offers->paidReady($package) && $this->offers->available($package->offer);
    }

    public function snapshot(LicensingPackage $package): array
    {
        $options = app(PartnerPlatform::class)->options();
        $partner = ! $package->is_free && ($package->global_credits || in_array($package->id, $options['packages'], true)) && $package->offer->producer_school_id === app(SchoolCapabilities::class)->officialSchoolId();

        $bonus = $partner && $package->global_credits ? $package->bonus_credits : 0;

        return [
            ...($partner ? ['partner_policy' => $options['policy'], 'bonus_credits' => $bonus] : []),
            'label' => $package->label, 'quantity' => $package->quantity + $bonus,
            'price_cents' => $package->price_cents, 'validity_days' => $package->validity_days,
            'is_free' => $package->is_free, 'recovery_policy' => $package->offer->recovery_policy,
        ];
    }

    public function addItem(int $orderId, string $itemKey, LicensingPackage $package, string $state = 'approved', ?string $offerCode = null, ?string $productCode = null): int
    {
        $snapshot = $this->snapshot($package);
        if ($offerCode !== null) {
            $snapshot['offer_code'] = $offerCode;
            $snapshot['product_code'] = $productCode;
        }

        return DB::table('licensing_order_items')->insertGetId([
            'order_id' => $orderId, 'item_key' => $itemKey, 'offer_id' => $package->offer_id, 'package_id' => $package->id,
            'quantity' => $snapshot['quantity'], 'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR), 'state' => $state,
        ]);
    }

    public function encrypt(#[SensitiveParameter] array $contact): string
    {
        return Crypt::encryptString(json_encode($contact, JSON_THROW_ON_ERROR));
    }

    public function buyer(stdClass $order): array
    {
        return $order->buyer_contact ? json_decode(Crypt::decryptString($order->buyer_contact), true, flags: JSON_THROW_ON_ERROR) : [];
    }

    public function issue(int $orderId, bool $resend = false): ?string
    {
        return DB::transaction(function () use ($orderId, $resend): ?string {
            $order = DB::table('licensing_orders')->lockForUpdate()->find($orderId);
            if (! $order || $order->verified_at || ! $order->buyer_contact || ! DB::table('licensing_order_items')->where('order_id', $orderId)->where('state', 'approved')->exists()) {
                return null;
            }
            if (! $resend && DB::table('licensing_claims')->where('order_id', $orderId)->whereNull('invalidated_at')->whereNull('used_at')->where('expires_at', '>', now())->exists()) {
                return null;
            }
            $token = Str::random(64);
            DB::table('licensing_claims')->where('order_id', $orderId)->whereNull('used_at')->whereNull('invalidated_at')->update(['invalidated_at' => now()]);
            DB::table('licensing_claims')->insert(['order_id' => $orderId, 'token_digest' => hash('sha256', $token), 'expires_at' => now()->addMinutes(30), 'purpose' => 'activation']);

            return $token;
        }, 3);
    }

    public function pending(#[SensitiveParameter] string $token): ?stdClass
    {
        if (! preg_match('/\A[a-zA-Z0-9]{64}\z/', $token)) {
            return null;
        }
        $claim = DB::table('licensing_claims')->where('token_digest', hash('sha256', $token))->whereNull('used_at')->whereNull('invalidated_at')->where('expires_at', '>', now())->first();

        return $claim ? DB::table('licensing_orders')->find($claim->order_id) : null;
    }

    public function globalCredits(int $orderId): int
    {
        return $this->globalCreditSummary($orderId)['credits'];
    }

    /** @return array{credits: int, bonus_credits: int} */
    public function globalCreditSummary(int $orderId): array
    {
        $items = DB::table('licensing_order_items')->where('order_id', $orderId)->where('state', 'approved')
            ->whereNotNull('snapshot->partner_policy')->get(['quantity', 'snapshot->bonus_credits as bonus_credits']);

        return ['credits' => (int) $items->sum('quantity'), 'bonus_credits' => (int) $items->sum('bonus_credits')];
    }

    public function eligibleSchools(User $user, int $producer, bool $global = false): Collection
    {
        $capabilities = app(SchoolCapabilities::class);

        return $user->schools()->where('schools.status', 'active')->where('schools.id', '!=', $producer)
            ->when($global, fn ($query) => $query->whereNotNull('schools.partner_since'))
            ->when($capabilities->exclusive(), fn ($query) => $query->where('schools.operating_mode', 'licensed')->where('schools.id', '!=', $capabilities->officialSchoolId() ?? 0))
            ->orderBy('schools.name')->get(['schools.id', 'schools.name', 'schools.slug']);
    }

    public function activate(#[SensitiveParameter] string $token, ?User $authenticated, #[SensitiveParameter] array $input): array
    {
        $pending = $this->pending($token);
        abort_unless($pending, 404, 'Convite inválido ou expirado.');
        $buyer = $this->buyer($pending);
        abort_unless(isset($buyer['email']), 422);

        return DB::transaction(function () use ($token, $pending, $buyer, $authenticated, $input): array {
            $existingUser = User::where('email', $buyer['email'])->lockForUpdate()->first();
            $global = $this->globalCredits($pending->id) > 0;
            if ($existingUser) {
                abort_unless($authenticated?->id === $existingUser->id && $existingUser->status === 'active', 403, 'Entre com a conta correspondente ao convite.');
                abort_if($global && $existingUser->is_superadmin, 403);
            } else {
                abort_if($authenticated !== null, 403, 'Saia da conta atual antes de ativar o convite.');
            }
            if ($global && ! $existingUser?->schools()->exists()) {
                $user = app(PartnerRegistration::class)->registerFromPurchase($pending, $buyer, $existingUser, $input);
            } elseif ($existingUser) {
                $user = $existingUser;
            } else {
                $data = Validator::make($input, ['password' => ['required', 'confirmed', Password::defaults()]])->validate();
                $user = User::create(['name' => $buyer['name'], 'email' => $buyer['email'], 'password' => $data['password'], 'is_superadmin' => false, 'status' => 'active']);
                $user->forceFill(['email_verified_at' => now()])->save();
            }
            $schools = $this->eligibleSchools($user, $pending->producer_school_id, $global);
            if ($schools->isEmpty()) {
                abort_if($global, 403, 'Use uma conta vinculada a uma escola parceira ativa.');
                abort_if(DB::table('platform_settings')->whereNotNull('partner_options')->exists(), 403, 'Use o cadastro de escolas autorizado antes de ativar este pedido.');
                abort_if($user->schools()->exists(), 403, 'Nenhuma escola elegível. Entre em contato com o produtor.');
                $school = School::create(['name' => $buyer['name'], 'slug' => 'escola-'.Str::lower((string) Str::ulid())]);
                $user->schools()->attach($school);
            } elseif ($schools->count() === 1) {
                $school = $schools->first();
                abort_if(isset($input['school_id']) && (int) $input['school_id'] !== $school->id, 403);
            } else {
                $school = $schools->firstWhere('id', (int) ($input['school_id'] ?? 0));
                if (! $school) {
                    throw ValidationException::withMessages(['school_id' => 'Selecione uma escola autorizada.']);
                }
            }
            School::whereIn('id', [$pending->producer_school_id, $school->id])->orderBy('id')->lockForUpdate()->get();
            abort_unless(app(SchoolCapabilities::class)->importLicensed($school->fresh()) && $user->schools()->whereKey($school->id)->exists(), 403);
            $order = DB::table('licensing_orders')->lockForUpdate()->find($pending->id);
            $claim = DB::table('licensing_claims')->where('order_id', $order->id)->where('token_digest', hash('sha256', $token))->whereNull('used_at')->whereNull('invalidated_at')->where('expires_at', '>', now())->lockForUpdate()->first();
            abort_unless($claim && ! $order->verified_at && DB::table('licensing_order_items')->where('order_id', $order->id)->where('state', 'approved')->exists(), 409);
            $partner = (bool) $school->fresh()->partner_since;
            if (! $partner && $this->globalCredits($order->id) > 0) {
                throw ValidationException::withMessages(['school_id' => 'Selecione uma escola parceira para receber os créditos globais.']);
            }
            if ($partner && DB::table('licensing_order_items')->where('order_id', $order->id)->where('state', 'approved')->whereNull('snapshot->partner_policy')->exists()) {
                throw ValidationException::withMessages(['school_id' => 'Este pacote é de uma licença específica. Selecione uma escola compatível ou solicite atendimento.']);
            }
            if (! $partner && app(SchoolCapabilities::class)->exclusive()) {
                $availableItems = DB::table('licensing_order_items')->where('order_id', $order->id)->where('state', 'approved')
                    ->whereNotIn('offer_id', SchoolLicense::where('licensee_school_id', $school->id)->where('state', 'suspended')->select('offer_id'))->exists();
                if (! $availableItems) {
                    throw ValidationException::withMessages(['school_id' => 'A licença está suspensa. Entre em contato com o EduFlow antes de ativar.']);
                }
            }
            DB::table('licensing_orders')->where('id', $order->id)->update(['target_school_id' => $school->id, 'buyer_user_id' => $user->id, 'verified_at' => now(), 'claim_state' => 'verified', 'updated_at' => now()]);
            DB::table('licensing_claims')->where('id', $claim->id)->update(['verified_at' => now(), 'used_at' => now()]);
            $this->grantVerified($order->id);

            return [$user, $school];
        }, 3);
    }

    public function grantVerified(int $orderId): void
    {
        DB::transaction(function () use ($orderId): void {
            $order = DB::table('licensing_orders')->find($orderId);
            if (! $order || ! $order->verified_at || ! $order->target_school_id) {
                return;
            }
            School::whereIn('id', [$order->producer_school_id, $order->target_school_id])->orderBy('id')->lockForUpdate()->get();
            $order = DB::table('licensing_orders')->lockForUpdate()->find($orderId);
            $target = School::findOrFail($order->target_school_id);
            abort_unless($order->producer_school_id !== $order->target_school_id && $target->status === 'active'
                && (app(SchoolCapabilities::class)->importLicensed($target) || ($target->operating_mode === null && ! app(SchoolCapabilities::class)->isOfficial($target))), 403);
            $buyer = $this->buyer($order);
            foreach (DB::table('licensing_order_items')->where('order_id', $orderId)->where('state', 'approved')->orderBy('offer_id')->lockForUpdate()->get() as $item) {
                if ($target->partner_since) {
                    app(SchoolWallet::class)->grantPurchase($target, $item->id);

                    continue;
                }
                if (isset(json_decode($item->snapshot, true, flags: JSON_THROW_ON_ERROR)['partner_policy'])) {
                    throw ValidationException::withMessages(['school_id' => 'O saldo global exige uma escola parceira ativa.']);
                }
                $offer = LicensingOffer::where('producer_school_id', $order->producer_school_id)->findOrFail($item->offer_id);
                $license = SchoolLicense::where('offer_id', $offer->id)->where('licensee_school_id', $order->target_school_id)->lockForUpdate()->first();
                if ($license?->state === 'suspended') {
                    continue;
                }
                if ($order->source === 'free') {
                    $used = DB::table('licensing_free_redemptions')->where('offer_id', $offer->id)->where('document_kind', $buyer['document_kind'])->where('document_key', $buyer['document_key'])->exists();
                    if ($used) {
                        throw ValidationException::withMessages(['document' => 'Benefício indisponível. Entre em contato com a escola.']);
                    }
                    DB::table('licensing_free_redemptions')->insert(['offer_id' => $offer->id, 'document_kind' => $buyer['document_kind'], 'document_key' => $buyer['document_key'], 'order_item_id' => $item->id, 'redeemed_at' => now()]);
                }
                if (! $license) {
                    $license = new SchoolLicense;
                    $license->forceFill(['offer_id' => $offer->id, 'producer_school_id' => $order->producer_school_id, 'licensee_school_id' => $order->target_school_id, 'state' => 'active'])->save();
                }
                $this->ledger->grant($license, $item->id);
            }
        }, 3);
    }

    public function resend(#[SensitiveParameter] string $token): void
    {
        if (! preg_match('/\A[a-zA-Z0-9]{64}\z/', $token)) {
            return;
        }
        $claim = DB::table('licensing_claims')->where('token_digest', hash('sha256', $token))->first();
        if ($claim && RateLimiter::attempt('licensing-resend:'.$claim->order_id, 3, fn () => true, 900)) {
            SendLicensingClaim::dispatch($claim->order_id, true);
        }
    }
}
