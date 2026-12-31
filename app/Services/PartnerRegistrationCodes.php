<?php

namespace App\Services;

use App\Models\School;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;
use stdClass;
use Throwable;

class PartnerRegistrationCodes
{
    public const int MAX_ATTEMPTS = 5;

    public function __construct(
        private PartnerPlatform $platform,
        private LicensingSettings $settings,
        private SchoolIntegrationConnections $connections,
        private SchoolTransactionalEmail $email,
    ) {}

    public function current(bool $lock = false): stdClass
    {
        $query = DB::table('partner_registrations')->where('id', session('partner_request'))
            ->where('invitation', false)->whereNotNull('whatsapp')->whereNull('used_at')->whereNull('revoked_at');
        $row = ($lock ? $query->lockForUpdate() : $query)->firstOrFail();
        abort_unless($this->platform->open() && $this->settings->allowsBuyer($row->email) && $row->user_id === auth()->id(), 403);

        return $row;
    }

    public function start(#[SensitiveParameter] array $registration): void
    {
        $registration['email_verified_at'] = null;
        $registration['token_hash'] = $this->deliver((object) $registration);
        $registration['expires_at'] = now()->addMinutes(10);
        DB::table('partner_registrations')->insert($registration);
        session(['partner_request' => $registration['id']]);
    }

    public function send(stdClass $row, #[SensitiveParameter] ?string $previousCode = null): void
    {
        $digest = $this->deliver($row, $previousCode);
        $updated = DB::table('partner_registrations')->where('id', $row->id)->where('token_hash', $row->token_hash)
            ->whereNull('used_at')->whereNull('revoked_at')->update([
                'token_hash' => $digest, 'expires_at' => now()->addMinutes(10),
                'code_attempts' => 0, 'updated_at' => now(),
            ]);
        abort_unless($updated, 409);
    }

    private function deliver(stdClass $row, #[SensitiveParameter] ?string $previousCode = null): string
    {
        $sender = $this->platform->registrationSender();
        if (! $sender) {
            throw ValidationException::withMessages(['code' => 'O envio está indisponível. Tente novamente mais tarde.']);
        }
        $viaWhatsApp = $row->email_verified_at !== null;
        do {
            $code = sprintf('%06d', random_int(0, 999999));
        } while ($code === $previousCode || hash_equals($row->token_hash ?? '', $this->digest($row, $code)));

        if ($viaWhatsApp) {
            $this->sendWhatsappCode($row->whatsapp, $code, $sender);
        } else {
            $this->limit($row->email);
            try {
                $this->email->partnerRegistration($this->connections, $sender, $row->email, $code);
            } catch (Throwable) {
                throw ValidationException::withMessages(['code' => 'Não conseguimos enviar o código por e-mail. Tente novamente.']);
            }
        }

        return $this->digest($row, $code);
    }

    public function sendWhatsappCode(string $phone, #[SensitiveParameter] string $code, ?School $sender = null): void
    {
        $sender ??= $this->platform->whatsappSender();
        if (! $sender) {
            throw ValidationException::withMessages(['code' => 'O envio está indisponível. Tente novamente mais tarde.']);
        }

        $this->limit($phone);
        try {
            $result = $this->connections->sendChait($sender, [
                'event' => 'school.registration_code', 'event_id' => (string) Str::ulid(),
                'whatsapp' => $phone, 'code' => $code, 'expires_in_minutes' => 10,
            ]);
        } catch (Throwable) {
            $result = [];
        }
        if (($result['status'] ?? null) !== 'accepted') {
            throw ValidationException::withMessages(['code' => 'Não conseguimos enviar o código por WhatsApp. Tente novamente.']);
        }
    }

    private function limit(string $destination): void
    {
        $key = 'partner-code:'.hash('sha256', $destination);
        if (RateLimiter::tooManyAttempts($key, 3)) {
            throw ValidationException::withMessages(['code' => 'Limite de envios atingido. Aguarde 15 minutos para pedir outro código.']);
        }
        RateLimiter::hit($key, 900);
    }

    public function expired(stdClass $row): bool
    {
        return now()->gte($row->expires_at) || $row->code_attempts >= self::MAX_ATTEMPTS;
    }

    public function matches(stdClass $row, #[SensitiveParameter] string $code): bool
    {
        if ($this->expired($row)) {
            throw ValidationException::withMessages(['code' => 'Este código não é mais válido. Solicite outro.']);
        }
        if (! hash_equals($row->token_hash, $this->digest($row, $code))) {
            DB::table('partner_registrations')->where('id', $row->id)->increment('code_attempts');

            return false;
        }

        return true;
    }

    private function digest(stdClass $row, #[SensitiveParameter] string $code): string
    {
        $channel = $row->email_verified_at ? 'whatsapp' : 'email';

        return hash_hmac('sha256', "partner:{$row->id}:{$channel}:{$code}", config('app.key'));
    }
}
