<?php

namespace App\Services;

use App\Models\School;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;
use Throwable;

class ProfileVerification
{
    public function __construct(
        private string $formId,
        private SchoolIntegrationConnections $connections,
        private SchoolTransactionalEmail $email,
    ) {}

    /**
     * @param  array{name: string, email: string, whatsapp?: ?string, password?: ?string}  $data
     * @return array<string, string>
     */
    public function request(User $user, #[SensitiveParameter] array $data): array
    {
        $email = Str::lower(trim($data['email']));
        $phone = filled($data['whatsapp'] ?? null) ? $data['whatsapp'] : null;
        if ($phone !== null && $phone !== $user->whatsapp) {
            try {
                $phone = app(CourseAccess::class)->whatsapp($data['whatsapp']);
            } catch (ValidationException $exception) {
                throw ValidationException::withMessages(['data.whatsapp' => $exception->getMessage()]);
            }
        }
        $changes = $targets = [];
        if ($email !== Str::lower($user->email)) {
            $changes['email'] = $targets['email'] = $email;
        }
        if ($phone !== $user->whatsapp) {
            if (! $phone) {
                throw ValidationException::withMessages(['data.whatsapp' => 'Informe um novo WhatsApp para substituir o número atual.']);
            }
            $changes['whatsapp'] = $targets['whatsapp'] = $phone;
        }
        if (filled($data['password'] ?? null)) {
            if (! $user->whatsapp) {
                throw ValidationException::withMessages(['data.password' => 'Antes de trocar a senha, cadastre e confirme seu WhatsApp em uma alteração separada.']);
            }
            $targets['currentEmail'] = $user->email;
            $targets['currentWhatsapp'] = $user->whatsapp;
            $changes['password'] = Hash::make($data['password']);
        }
        if ($data['name'] !== $user->name) {
            $changes['name'] = $data['name'];
            if (! $targets) {
                $targets['currentEmail'] = $user->email;
            }
        }
        if (! $targets) {
            if (! $user->email_verified_at) {
                $targets['currentEmail'] = $user->email;
            }
            if ($user->whatsapp && ! $user->whatsapp_verified_at) {
                $targets['currentWhatsapp'] = $user->whatsapp;
            }
        }
        if (! $targets) {
            throw ValidationException::withMessages(['data.currentPassword' => 'Altere pelo menos um dado do perfil antes de solicitar os códigos.']);
        }

        $this->locked($user, fn () => $this->issue($user, $changes, $targets));

        return $targets;
    }

    /**
     * @param  array<string, string>  $changes
     * @param  array<string, string>  $targets
     */
    private function issue(User $user, #[SensitiveParameter] array $changes, array $targets): void
    {
        $sender = School::where('status', 'active')->find(app(SchoolCapabilities::class)->officialSchoolId());
        $hasEmail = isset($targets['email']) || isset($targets['currentEmail']);
        $hasPhone = isset($targets['whatsapp']) || isset($targets['currentWhatsapp']);
        if (! $sender || ($hasEmail && (! $sender->smtp_enabled || ! $sender->smtp_verified_at))
            || ($hasPhone && (! $sender->chait_enabled || ! $sender->chait_verified_at || ! $sender->getRawOriginal('chait_webhook_url')))) {
            throw ValidationException::withMessages(['verification' => 'O envio de códigos está indisponível. Tente novamente mais tarde ou fale com o suporte.']);
        }
        foreach (['user:'.$user->id, ...array_values($targets)] as $value) {
            if (! RateLimiter::attempt('profile-send:'.hash('sha256', $value), 3, fn (): bool => true, 900)) {
                throw ValidationException::withMessages(['verification' => 'Limite de envios atingido. Aguarde 15 minutos para pedir novos códigos.']);
            }
        }

        $previous = Cache::get($this->key($user))['digests'] ?? [];
        $codes = $digests = [];
        foreach ($targets as $field => $destination) {
            do {
                $code = sprintf('%06d', random_int(0, 999999));
            } while (in_array($code, $codes, true) || ($previous[$field] ?? null) === $this->digest($user, $field, $code));
            $codes[] = $code;
            $digests[$field] = $this->digest($user, $field, $code);
            $viaPhone = in_array($field, ['whatsapp', 'currentWhatsapp'], true);
            try {
                if ($viaPhone) {
                    $result = $this->connections->sendChait($sender, [
                        'event' => 'school.profile_code', 'event_id' => (string) Str::ulid(),
                        'whatsapp' => $destination, 'code' => $code, 'expires_in_minutes' => 10,
                    ]);
                    $sent = ($result['status'] ?? null) === 'accepted';
                } else {
                    $this->email->profileCode($this->connections, $sender, $destination, $code);
                    $sent = true;
                }
            } catch (Throwable) {
                $sent = false;
            }
            if (! $sent) {
                $channel = $viaPhone ? 'WhatsApp' : 'e-mail';
                throw ValidationException::withMessages(['verification' => "Não conseguimos enviar o código por {$channel}. Tente novamente."]);
            }
        }

        $expires = now()->addMinutes(10)->timestamp;
        $attempts = 0;
        $version = $this->version($user);
        Cache::put($this->key($user), compact('changes', 'targets', 'digests', 'expires', 'attempts', 'version'), $expires - now()->timestamp);
    }

    public function resend(User $user): void
    {
        $this->locked($user, function () use ($user): void {
            $pending = $this->pending($user);
            $this->issue($user, $pending['changes'], $pending['targets']);
        });
    }

    public function cancel(User $user): void
    {
        $this->locked($user, function () use ($user): void {
            Cache::forget($this->key($user));
        });
    }

    /** @param array<string, string> $codes */
    public function confirm(User $user, #[SensitiveParameter] array $codes): void
    {
        $this->locked($user, function () use ($user, $codes): void {
            $pending = $this->pending($user);
            $errors = [];
            foreach ($pending['digests'] as $field => $expected) {
                if (! hash_equals($expected, $this->digest($user, $field, $codes[$field] ?? ''))) {
                    $errors['data.'.$field.'Code'] = 'Código incorreto. Confira os seis dígitos.';
                }
            }
            if ($errors) {
                if (++$pending['attempts'] >= 5) {
                    Cache::forget($this->key($user));
                    throw ValidationException::withMessages(['verification' => 'Limite de tentativas atingido. Volte ao perfil e comece de novo.']);
                }
                Cache::put($this->key($user), $pending, $pending['expires'] - now()->timestamp);
                throw ValidationException::withMessages($errors);
            }

            DB::transaction(function () use ($user, $pending): void {
                $current = User::lockForUpdate()->findOrFail($user->id);
                abort_unless($current->status === 'active' && ! $current->is_superadmin, 403);
                if ($pending['version'] !== $this->version($current)) {
                    throw ValidationException::withMessages(['verification' => 'Seu perfil mudou. Recarregue a página e comece de novo.']);
                }
                $changes = $pending['changes'];
                if (isset($changes['email']) && User::where('email', $changes['email'])->whereKeyNot($current)->exists()) {
                    throw ValidationException::withMessages(['verification' => 'Este e-mail já está em uso. Volte ao perfil e escolha outro.']);
                }
                if (isset($pending['targets']['email']) || isset($pending['targets']['currentEmail'])) {
                    $changes['email_verified_at'] = now();
                }
                if (isset($pending['targets']['whatsapp']) || isset($pending['targets']['currentWhatsapp'])) {
                    $changes['whatsapp_verified_at'] = now();
                }
                if (isset($changes['password'])) {
                    $changes['remember_token'] = Str::random(60);
                }
                $current->forceFill($changes)->save();
            });
            Cache::forget($this->key($user));
            $user->refresh();
        });
    }

    /** @return array{changes: array<string, string>, targets: array<string, string>, digests: array<string, string>, expires: int, attempts: int, version: string} */
    private function pending(User $user): array
    {
        $pending = Cache::get($this->key($user));
        if (! $pending || $pending['version'] !== $this->version($user) || ! is_int($pending['expires'] ?? null) || $pending['expires'] <= now()->timestamp) {
            throw ValidationException::withMessages(['verification' => 'Esta solicitação expirou. Volte ao perfil e solicite novos códigos.']);
        }

        return $pending;
    }

    private function locked(User $user, Closure $callback): void
    {
        if (Cache::lock($this->key($user).':lock', 60)->get($callback) === false) {
            throw ValidationException::withMessages(['verification' => 'Aguarde o fim da solicitação anterior e tente novamente.']);
        }
    }

    private function key(User $user): string
    {
        return 'profile:'.$user->id.':'.hash('sha256', session()->getId().':'.$this->formId);
    }

    private function version(User $user): string
    {
        return hash('sha256', serialize($user->only(['name', 'email', 'whatsapp', 'password'])));
    }

    private function digest(User $user, string $field, #[SensitiveParameter] string $code): string
    {
        return hash_hmac('sha256', $this->key($user).':'.$field.':'.$code, config('app.key'));
    }
}
