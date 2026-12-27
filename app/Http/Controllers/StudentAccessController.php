<?php

namespace App\Http\Controllers;

use App\Jobs\SendStudentRecoveryCode;
use App\Models\Lead;
use App\Models\School;
use App\Services\BrandColor;
use App\Services\CourseAccess;
use Illuminate\Auth\SessionGuard;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;
use Throwable;

class StudentAccessController extends Controller
{
    public function loginForm(School $studentSchool): Response
    {
        return $this->page($studentSchool, 'login', 'Entrar');
    }

    public function login(Request $request, School $studentSchool): RedirectResponse
    {
        $input = $request->validate(['identifier' => 'required|string|max:255', 'password' => 'required|string|max:72']);
        $identity = $this->identity($input['identifier']);
        $account = $this->account($studentSchool, $input['identifier'])->first();
        $accountKey = $account ? 'student-login-account:'.$studentSchool->id.':'.$account->id : null;
        if ($accountKey !== null && RateLimiter::tooManyAttempts($accountKey, 5)) {
            throw ValidationException::withMessages(['identifier' => 'Aguarde 15 minutos antes de tentar novamente.']);
        }
        $key = 'student-login:'.$studentSchool->id.':'.hash('sha256', json_encode($identity).'|'.$request->ip());
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['identifier' => 'Aguarde um minuto antes de tentar novamente.']);
        }

        if ($identity === [] || strlen($input['password']) > 72 || ! $this->guard()->attemptWhen(
            $identity + ['school_id' => $studentSchool->id, 'password' => $input['password']],
            fn (Lead $lead): bool => $this->credentialsUsable($lead),
        )) {
            RateLimiter::hit($key, 60);
            if ($accountKey !== null) {
                RateLimiter::hit($accountKey, 900);
            }
            throw ValidationException::withMessages(['identifier' => 'E-mail, WhatsApp ou senha inválidos.']);
        }

        RateLimiter::clear($key);
        if ($accountKey !== null) {
            RateLimiter::clear($accountKey);
        }
        $lead = $this->guard()->user();
        $request->session()->put('student_password_version', $this->version($lead));

        return $this->redirect($studentSchool, $lead->must_change_password ? 'change' : 'courses');
    }

    public function logout(Request $request, School $studentSchool): RedirectResponse
    {
        if ($this->guard()->user()?->school_id === $studentSchool->id) {
            $this->endSession($request);
        }

        return $this->redirect($studentSchool, 'login');
    }

    public function courses(Request $request, School $studentSchool): Response|RedirectResponse
    {
        $lead = $this->student($request, $studentSchool);

        return match (true) {
            $lead === null => $this->redirect($studentSchool, 'login'),
            default => $this->page($studentSchool, 'courses', 'Meus Cursos', [
                'firstName' => Str::of($lead->name ?? '')->trim()->explode(' ')->first(),
                'courses' => $studentSchool->courses()->publiclyVisible()->whereIn('id', $lead->enrollments()
                    ->where('school_id', $studentSchool->id)->where('status', 'active')->select('course_id'))
                    ->select(['id', 'slug', 'title', 'cover_path', 'cover_design'])->withCoverCounts($lead)->orderBy('title')->get(),
                'acquiredPlans' => $lead->enrollments()->where('school_id', $studentSchool->id)->where('status', 'active')
                    ->with('plan:id,name')->get(['id', 'course_id', 'plan_id'])->groupBy('course_id'),
                'issuedCertificates' => $lead->issuedCertificates()->finalized()->where('school_id', $studentSchool->id)
                    ->latest('issued_at')->orderByDesc('id')->get(['id', 'certificate_title_snapshot', 'course_title_snapshot', 'issued_at', 'status']),
            ]),
        };
    }

    public function changeForm(Request $request, School $studentSchool): Response|RedirectResponse
    {
        $lead = $this->student($request, $studentSchool);

        return $lead
            ? $this->page($studentSchool, 'change', $lead->must_change_password ? 'Crie sua senha pessoal' : 'Alterar senha', [
                'initialPassword' => $lead->must_change_password,
            ])
            : $this->redirect($studentSchool, 'login');
    }

    public function change(Request $request, School $studentSchool): RedirectResponse
    {
        $lead = $this->student($request, $studentSchool);
        if (! $lead) {
            return $this->redirect($studentSchool, 'login');
        }
        $currentPassword = $lead->must_change_password ? null : $request->validate(['current_password' => 'required|string|max:72'])['current_password'];
        $password = $this->newPassword($request);
        $changed = DB::transaction(function () use ($lead, $currentPassword, $password): ?Lead {
            $current = Lead::whereKey($lead->id)->where('school_id', $lead->school_id)->lockForUpdate()->first();
            if (! $current || $this->version($current) !== $this->version($lead) || ! $this->credentialsUsable($current)) {
                return null;
            }
            if (! $current->must_change_password && ($currentPassword === null || strlen($currentPassword) > 72 || ! Hash::check($currentPassword, $current->password))) {
                throw ValidationException::withMessages(['current_password' => 'A senha atual está incorreta.']);
            }
            if (Hash::check($password, $current->password)) {
                throw ValidationException::withMessages(['password' => 'Escolha uma senha diferente da senha atual.']);
            }

            $this->replacePassword($current, $password);

            return $current;
        }, 3);

        if (! $changed) {
            $this->endSession($request);

            return $this->redirect($studentSchool, 'login');
        }

        $this->guard()->login($changed);
        $request->session()->put('student_password_version', $this->version($changed));

        return $this->redirect($studentSchool, 'courses')->with('status', 'Senha alterada.');
    }

    public function recoverForm(School $studentSchool): Response
    {
        return $this->page($studentSchool, 'recover', 'Recuperar senha');
    }

    public function recover(Request $request, School $studentSchool): RedirectResponse
    {
        $identifier = $request->validate(['identifier' => 'required|string|max:255'])['identifier'];
        $id = (string) Str::ulid();
        $delivery = DB::transaction(function () use ($studentSchool, $identifier, $id): ?array {
            $lead = $this->account($studentSchool, $identifier)->lockForUpdate()->first();
            if (! $lead || ($lead->password_reset_challenge['issued'] ?? 0) > now()->subMinute()->timestamp) {
                return null;
            }

            $previous = $lead->password_reset_challenge;
            do {
                $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            } while ($previous && hash_equals($previous['digest'], $this->digest($lead, $previous['id'], $code)));

            $lead->forceFill(['password_reset_challenge' => [
                'id' => $id,
                'digest' => $this->digest($lead, $id, $code),
                'issued' => now()->timestamp,
                'expires' => now()->addMinutes(10)->timestamp,
                'attempts' => 0,
            ]])->save();

            return ['lead_id' => $lead->id, 'code' => $code];
        }, 3);

        if ($delivery !== null) {
            foreach (['email', 'chait'] as $channel) {
                try {
                    SendStudentRecoveryCode::dispatch($studentSchool->id, $delivery['lead_id'], $id, $channel, $delivery['code'])->afterCommit();
                } catch (Throwable) {
                    Log::warning('Falha ao agendar recuperação de senha', ['school_id' => $studentSchool->id, 'channel' => $channel]);
                }
            }
        }

        return $this->redirect($studentSchool, 'reset')->with('status', 'Se a conta estiver cadastrada, você receberá um código nos canais disponíveis.');
    }

    public function resetForm(School $studentSchool): Response
    {
        return $this->page($studentSchool, 'reset', 'Redefinir senha');
    }

    public function reset(Request $request, School $studentSchool): RedirectResponse
    {
        $input = $request->validate(['identifier' => 'required|string|max:255', 'code' => ['required', 'string', 'regex:/\A[0-9]{6}\z/']]);
        $password = $this->newPassword($request);
        $leadId = DB::transaction(function () use ($studentSchool, $input, $password): ?int {
            $lead = $this->account($studentSchool, $input['identifier'])->lockForUpdate()->first();
            $challenge = $lead?->password_reset_challenge;
            if (! $challenge || $challenge['expires'] <= now()->timestamp || $challenge['attempts'] >= 5) {
                return null;
            }
            if (! hash_equals($challenge['digest'], $this->digest($lead, $challenge['id'], $input['code']))) {
                $challenge['attempts']++;
                $lead->forceFill(['password_reset_challenge' => $challenge])->save();

                return null;
            }

            if ($lead->must_change_password && Hash::check($password, $lead->password)) {
                throw ValidationException::withMessages(['password' => 'Escolha uma senha diferente da senha temporária.']);
            }

            $this->replacePassword($lead, $password);

            return $lead->id;
        }, 3);

        if ($leadId === null) {
            throw ValidationException::withMessages(['code' => 'Código inválido ou expirado. Solicite outro código se necessário.']);
        }
        if ($this->guard()->id() === $leadId) {
            $this->endSession($request);
        }

        return $this->redirect($studentSchool, 'login')->with('status', 'Senha redefinida. Entre com a nova senha.');
    }

    private function guard(): SessionGuard
    {
        return Auth::guard('student');
    }

    private function endSession(Request $request): void
    {
        $this->guard()->logout();
        $request->session()->forget('student_password_version');
        $request->session()->regenerate(true);
    }

    private function student(Request $request, School $school): ?Lead
    {
        $lead = $this->guard()->user();
        if (! $lead || $lead->school_id !== $school->id) {
            return null;
        }
        if (! $this->credentialsUsable($lead) || $request->session()->get('student_password_version') !== $this->version($lead)) {
            $this->endSession($request);

            return null;
        }

        return $lead;
    }

    private function credentialsUsable(Lead $lead): bool
    {
        return filled($lead->password) && (! $lead->must_change_password || $lead->temporary_password_expires_at?->isFuture());
    }

    private function version(Lead $lead): string
    {
        return $this->guard()->hashPasswordForCookie((string) $lead->password);
    }

    private function identity(string $identifier): array
    {
        $identifier = trim($identifier);
        if (str_contains($identifier, '@')) {
            return ['email' => Str::lower($identifier)];
        }

        try {
            return ['whatsapp_normalized' => app(CourseAccess::class)->whatsapp($identifier)];
        } catch (ValidationException) {
            return [];
        }
    }

    /** @return Builder<Lead> */
    private function account(School $school, string $identifier): Builder
    {
        $query = Lead::where('school_id', $school->id)->whereNotNull('password');
        $identity = $this->identity($identifier);

        return $identity === [] ? $query->whereRaw('1 = 0') : $query->where($identity);
    }

    private function digest(Lead $lead, string $id, #[SensitiveParameter] string $code): string
    {
        return hash_hmac('sha256', "student-recovery:{$lead->school_id}:{$lead->id}:{$id}:{$code}", config('app.key'));
    }

    private function newPassword(Request $request): string
    {
        $password = $request->validate(['password' => ['required', 'string', 'max:72', 'confirmed', Password::min(6)]])['password'];
        if (strlen($password) > 72) {
            throw ValidationException::withMessages(['password' => 'A senha excede o tamanho máximo.']);
        }

        return $password;
    }

    private function replacePassword(Lead $lead, #[SensitiveParameter] string $password): void
    {
        $lead->forceFill([
            'password' => Hash::make($password),
            'must_change_password' => false,
            'temporary_password_expires_at' => null,
            'password_reset_challenge' => null,
        ])->save();
        RateLimiter::clear('student-login-account:'.$lead->school_id.':'.$lead->id);
    }

    private function page(School $school, string $screen, string $title, array $data = []): Response
    {
        $brandInk = app(BrandColor::class)->onSurface($school->primary_color);
        $view = $screen === 'courses' ? 'public.student-courses' : 'public.student-access';

        return response()->view($view, compact('school', 'screen', 'title', 'brandInk') + $data)->header('Cache-Control', 'private, no-store');
    }

    private function redirect(School $school, string $screen): RedirectResponse
    {
        return redirect()->route('student.'.$screen, $school->slug)->header('Cache-Control', 'private, no-store');
    }
}
