<?php

namespace App\Services;

use App\Models\School;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

class SupportWhatsappVerification
{
    public function __construct(private PartnerRegistrationCodes $codes, private CourseAccess $access) {}

    public function send(School $school, string $number): string
    {
        $phone = $this->access->whatsapp($number);

        $this->locked($school, function (string $key) use ($school, $phone): void {
            if ($school->supportWhatsapp() === $phone) {
                throw ValidationException::withMessages(['whatsapp' => 'Este WhatsApp já está confirmado.']);
            }
            if (! RateLimiter::attempt('support-whatsapp-send:'.auth()->id(), 3, fn (): bool => true, 900)) {
                throw ValidationException::withMessages(['whatsapp' => 'Limite de envios atingido. Aguarde 15 minutos para pedir outro código.']);
            }

            $previous = Cache::get($key);
            do {
                $code = sprintf('%06d', random_int(0, 999999));
            } while ($previous && hash_equals($previous['digest'], $this->digest($key, $previous['phone'], $code)));

            $this->codes->sendWhatsappCode($phone, $code);
            $expires = now()->addMinutes(10);
            Cache::put($key, [
                'phone' => $phone, 'previous' => $school->whatsapp, 'digest' => $this->digest($key, $phone, $code),
                'attempts' => 0, 'expires' => $expires->timestamp,
            ], $expires);
        });

        return $phone;
    }

    public function confirm(School $school, string $phone, #[SensitiveParameter] string $code): void
    {
        $this->locked($school, function (string $key) use ($school, $phone, $code): void {
            $pending = Cache::get($key);
            if (! $pending || $pending['phone'] !== $phone || ! is_int($pending['expires'] ?? null) || $pending['expires'] <= now()->timestamp) {
                throw ValidationException::withMessages(['code' => 'Código inválido ou expirado. Solicite outro código.']);
            }
            if (! hash_equals($pending['digest'], $this->digest($key, $phone, $code))) {
                if (++$pending['attempts'] >= PartnerRegistrationCodes::MAX_ATTEMPTS) {
                    Cache::forget($key);
                    throw ValidationException::withMessages(['code' => 'Limite de tentativas atingido. Solicite outro código.']);
                }
                Cache::put($key, $pending, $pending['expires'] - now()->timestamp);
                throw ValidationException::withMessages(['code' => 'Código incorreto. Confira os seis dígitos.']);
            }

            DB::transaction(function () use ($school, $pending): void {
                $current = School::lockForUpdate()->findOrFail($school->id);
                Gate::authorize('update', $current);
                if ($current->whatsapp !== $pending['previous']) {
                    throw ValidationException::withMessages(['code' => 'O WhatsApp da escola mudou. Recarregue a página e solicite outro código.']);
                }
                School::whereKey($current)->update(['whatsapp' => $pending['phone'], 'whatsapp_verified_at' => now()]);
            });
            Cache::forget($key);
            $school->refresh();
        });
    }

    private function locked(School $school, Closure $callback): void
    {
        Gate::authorize('update', $school);
        abort_unless($school->requiresIntegrationAccess() && $school->status === 'active', 403);
        $key = 'support-whatsapp:'.$school->id.':'.auth()->id().':'.hash('sha256', session()->getId());
        if (Cache::lock($key.':lock', 60)->get(fn () => $callback($key)) === false) {
            throw ValidationException::withMessages(['code' => 'Aguarde o fim da solicitação anterior e tente novamente.']);
        }
    }

    private function digest(string $key, string $phone, #[SensitiveParameter] string $code): string
    {
        return hash_hmac('sha256', $key.':'.$phone.':'.$code, config('app.key'));
    }
}
