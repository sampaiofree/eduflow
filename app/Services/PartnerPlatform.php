<?php

namespace App\Services;

use App\Models\LicensingOffer;
use App\Models\LicensingPackage;
use App\Models\School;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class PartnerPlatform
{
    public const MODES = ['invite' => 'Somente por convite', 'admin' => 'Somente pelo Super Admin', 'public' => 'Cadastro gratuito (conta + escola)'];

    public function options(bool $lock = false): array
    {
        $query = DB::table('platform_settings')->where('id', 1);
        $options = ($lock ? $query->lockForUpdate() : $query)->value('partner_options');

        return json_decode($options ?? '{}', true, flags: JSON_THROW_ON_ERROR) + [
            'mode' => 'invite', 'welcome' => 'off', 'quantity' => null, 'validity' => null, 'email_limit' => 60,
            'packages' => [], 'quota' => 100, 'policy' => LicensingOffer::DEFAULT_RECOVERY_POLICY,
        ];
    }

    public function packages(): Collection
    {
        return LicensingPackage::whereHas('offer', fn ($q) => $q->where('producer_school_id', app(SchoolCapabilities::class)->officialSchoolId()))
            ->whereNotNull('published_at')->where('is_free', false)->where('global_credits', false)->with('offer.producer')->orderBy('price_cents')->get();
    }

    public function configure(array $input): void
    {
        $official = app(LicensingContext::class)->creditProducer();
        abort_unless(auth()->user()->is_superadmin && app(SchoolCapabilities::class)->isOfficial($official), 403);
        $data = Validator::make($input, [
            'packages' => 'sometimes|array|max:50', 'packages.*' => 'integer|distinct',
            'mode' => 'required|in:invite,admin,public', 'welcome' => 'required|in:off,automatic,manual',
            'quantity' => 'nullable|required_unless:welcome,off|integer|between:1,10000',
            'validity' => 'nullable|integer|between:1,3650', 'email_limit' => 'required|integer|between:1,5000', 'quota' => 'required|integer|between:1,10000',
            'policy' => 'required|array:enabled,days,limit,free,block_certificate,timezone',
            'policy.enabled' => 'required|boolean', 'policy.days' => 'required|integer|between:0,365', 'policy.limit' => 'required|integer|between:0,10',
            'policy.free' => 'required|boolean', 'policy.block_certificate' => 'required|boolean', 'policy.timezone' => 'required|in:America/Sao_Paulo',
        ], [
            'quantity.required_unless' => 'Informe quantos créditos cada escola receberá nas boas-vindas.',
            'quantity.between' => 'Informe de 1 a 10.000 créditos por escola.',
            'validity.between' => 'Informe uma validade de 1 a 3.650 dias ou deixe em branco.',
        ])->validate();
        DB::transaction(function () use ($data, $official): void {
            $before = $this->options(true);
            $data['packages'] = array_map('intval', $data['packages'] ?? []);
            if (array_diff($data['packages'], $this->packages()->modelKeys())) {
                throw ValidationException::withMessages(['packages' => 'Escolha pacotes pagos publicados pela escola oficial.']);
            }
            DB::table('platform_settings')->where('id', 1)->update(['partner_options' => json_encode($data, JSON_THROW_ON_ERROR)]);
            $this->audit($official->id, 'partner_settings', ['before' => $before, 'after' => $data]);
        });
    }

    public function audit(int $school, string $action, array $metadata): void
    {
        DB::table('licensing_audits')->insert(['scope_school_id' => $school, 'actor_id' => auth()->id(), 'action' => $action, 'moment' => now(), 'metadata' => json_encode($metadata, JSON_THROW_ON_ERROR)]);
    }

    public function open(bool $lock = false): bool
    {
        return app(LicensingSettings::class)->enabled() && $this->options($lock)['mode'] === 'public';
    }

    public function registrationAvailable(bool $lock = false): bool
    {
        return $this->open($lock) && ($this->autoConfirmRegistration() || $this->sender() !== null);
    }

    public function publicRegistrationAvailable(): bool
    {
        return $this->open() && ($this->autoConfirmRegistration() || $this->registrationSender() !== null);
    }

    public function registrationSender(): ?School
    {
        $school = $this->whatsappSender();

        return $school?->smtp_enabled && $school->smtp_verified_at ? $school : null;
    }

    public function whatsappSender(): ?School
    {
        $school = School::whereKey(app(SchoolCapabilities::class)->officialSchoolId())->where('status', 'active')->first();

        return $school?->chait_enabled && $school->chait_verified_at && $school->getRawOriginal('chait_webhook_url') ? $school : null;
    }

    public function autoConfirmRegistration(): bool
    {
        return app()->environment('local') && config('eduflow.licensing.auto_confirm_registration') === true;
    }

    public function sender(): ?School
    {
        return School::whereKey(app(SchoolCapabilities::class)->officialSchoolId())->where('status', 'active')->where('smtp_enabled', true)->whereNotNull('smtp_verified_at')->first();
    }

    public function emailReady(School $school, bool $verified = false): bool
    {
        if ($school->requiresIntegrationAccess()) {
            return $school->integrations_access && $school->smtp_enabled && $school->smtp_verified_at !== null;
        }

        return $school->smtp_enabled && (! $verified || $school->smtp_verified_at !== null);
    }

    public function chaitReady(School $school, bool $verified = false): bool
    {
        if ($school->requiresIntegrationAccess() && ! $school->integrations_access) {
            return false;
        }

        return $school->chait_enabled && ((! $verified && ! $school->requiresIntegrationAccess())
            || ($school->chait_verified_at && $school->getRawOriginal('chait_webhook_url')));
    }

    public function enrollmentDeliveryReady(School $school): bool
    {
        return $this->emailReady($school, true) || $this->chaitReady($school, true);
    }

    public function usesSupport(School $school): bool
    {
        return $school->requiresIntegrationAccess() && ! $this->enrollmentDeliveryReady($school);
    }

    public function missingSupport(School $school): bool
    {
        return $this->usesSupport($school) && blank($school->supportWhatsapp());
    }

    public function transport(School $school): School
    {
        if ($school->requiresIntegrationAccess() && ! $this->emailReady($school)) {
            throw ValidationException::withMessages(['email' => 'Envio de e-mail indisponível nesta escola.']);
        }

        return $school;
    }
}
