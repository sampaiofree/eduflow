<?php

namespace App\Services;

use App\Models\School;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class PartnerRegistration
{
    public function __construct(private PartnerPlatform $platform, private LicensingSettings $settings) {}

    /** @return array{User, School}|null */
    public function start(#[\SensitiveParameter] array $data, ?User $user = null, bool $invitation = false): ?array
    {
        $email = Str::lower(trim($user?->email ?? $data['email']));
        abort_unless($this->settings->enabled() && $this->settings->allowsBuyer($email), 403);
        if ($invitation) {
            app(LicensingContext::class)->creditProducer();
            abort_unless(auth()->user()->is_superadmin, 403);
        } else {
            abort_unless($this->platform->open(), 404);
            abort_if($user && ($user->status !== 'active' || $user->is_superadmin || $user->schools()->exists()), 403);
            if (! $user && User::where('email', $email)->exists()) {
                throw ValidationException::withMessages(['email' => 'Entre com seu e-mail ou recupere a senha para continuar.']);
            }
        }
        $schoolId = $invitation ? ($data['school_id'] ?? null) : null;
        $school = $schoolId ? School::findOrFail($schoolId) : null;
        if ($invitation) {
            $this->validateInvitation($email, $school);
        }
        $autoConfirm = ! $invitation && $this->platform->autoConfirmRegistration();
        $sender = $autoConfirm ? null : $this->confirmationSender($email);
        $id = (string) Str::uuid();
        $token = Str::random(64);
        $schoolName = $school?->name ?? $data['school_name'];
        $registration = [
            'id' => $id, 'email' => $email, 'name' => $user?->name ?? $data['name'], 'user_id' => $user?->id,
            'password_hash' => ! $user && ! $invitation ? Hash::make($data['password']) : null,
            'school_name' => $schoolName, 'school_id' => $school?->id,
            'invitation' => $invitation, 'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addMinutes(30), 'created_at' => now(), 'updated_at' => now(),
        ];
        if ($autoConfirm) {
            return DB::transaction(function () use ($registration, $token, $user, $data): array {
                DB::table('partner_registrations')->insert($registration);

                return $this->confirm($token, $user, $data['password'] ?? null);
            }, 3);
        }

        DB::table('partner_registrations')->insert($registration);
        if (! $invitation) {
            session(['partner_request' => $id]);
        }
        $this->sendConfirmation($sender, $token, $email, $schoolName);

        return null;
    }

    public function resend(string $id): void
    {
        $row = DB::table('partner_registrations')->find($id);
        abort_unless($row && ! $row->used_at && ! $row->revoked_at, 404);
        if ($row->invitation) {
            abort_unless(auth()->user()?->is_superadmin, 403);
            app(LicensingContext::class)->creditProducer();
            $this->validateInvitation($row->email, $row->school_id ? School::findOrFail($row->school_id) : null);
        } else {
            abort_unless($this->platform->open() && session('partner_request') === $id, 403);
        }
        $sender = $this->confirmationSender($row->email);
        $token = Str::random(64);
        $updated = DB::table('partner_registrations')->where('id', $id)->whereNull('used_at')->whereNull('revoked_at')->update(['token_hash' => hash('sha256', $token), 'expires_at' => now()->addMinutes(30), 'updated_at' => now()]);
        abort_unless($updated, 404);
        $this->sendConfirmation($sender, $token, $row->email, $row->school_name);
    }

    private function validateInvitation(string $email, ?School $school): void
    {
        abort_if($school && ($school->status !== 'active' || ! $school->partner_since || ! app(SchoolCapabilities::class)->isLicensed($school)), 403);
        if (! $school && $this->platform->options()['mode'] === 'admin') {
            throw ValidationException::withMessages(['invite.school_name' => 'Selecione uma escola já cadastrada para enviar o convite.']);
        }
        $recipient = User::where('email', $email)->first();
        if ($recipient && ($recipient->status !== 'active' || $recipient->is_superadmin)) {
            throw ValidationException::withMessages(['invite.email' => 'Escolha uma conta ativa de responsável.']);
        }
        if (! $school && $recipient?->schools()->exists()) {
            throw ValidationException::withMessages(['invite.email' => 'Essa conta já tem uma escola. Selecione a escola de destino antes de convidar.']);
        }
    }

    private function confirmationSender(string $email): School
    {
        $sender = $this->platform->sender();
        if (! $sender) {
            throw ValidationException::withMessages(['email' => 'O envio de confirmações está temporariamente indisponível. Tente novamente mais tarde.']);
        }
        $key = 'partner-confirm:'.hash('sha256', $email);
        abort_if(RateLimiter::tooManyAttempts($key, 3), 429);
        RateLimiter::hit($key, 900);

        return $sender;
    }

    private function sendConfirmation(School $sender, #[\SensitiveParameter] string $token, string $email, string $schoolName): void
    {
        $url = rtrim(config('app.url'), '/').route('partner.confirm', $token, false);
        try {
            app(SchoolIntegrationConnections::class)->sendEmail($sender, $email, 'Confirme seu acesso ao EduFlow', "Confirme seu e-mail para acessar a escola {$schoolName} em até 30 minutos.\n\n{$url}\n\nSe você não solicitou este acesso, ignore a mensagem.");
        } catch (\Throwable) {
            throw ValidationException::withMessages(['email' => 'Não conseguimos enviar a confirmação. Tente novamente mais tarde.']);
        }
    }

    public function pending(string $token): object
    {
        return DB::table('partner_registrations')->where('token_hash', hash('sha256', $token))->whereNull('revoked_at')->whereNull('used_at')->firstOrFail();
    }

    /** @return array{User, School} */
    public function confirm(#[\SensitiveParameter] string $token, ?User $actor, #[\SensitiveParameter] ?string $password): array
    {
        return DB::transaction(function () use ($token, $actor, $password): array {
            $mode = $this->platform->options(true)['mode'];
            $row = DB::table('partner_registrations')->where('token_hash', hash('sha256', $token))->whereNull('used_at')->whereNull('revoked_at')->where('expires_at', '>', now())->lockForUpdate()->firstOrFail();
            abort_unless($this->settings->enabled() && $this->settings->allowsBuyer($row->email) && ($row->invitation ? ($mode !== 'admin' || $row->school_id) : $mode === 'public'), 403);
            $user = User::where('email', $row->email)->lockForUpdate()->first();
            if ($user) {
                abort_unless($actor?->is($user) && $user->status === 'active' && ! $user->is_superadmin && ($row->invitation || (int) $row->user_id === $user->id), 403);
                abort_if(! $row->school_id && $user->schools()->exists(), 409);
            } else {
                abort_if($actor || $row->user_id, 403);
                if ($row->invitation) {
                    validator(['password' => $password], ['password' => ['required', Password::min(12)->letters()->numbers()]])->validate();
                } elseif (session('partner_request') !== $row->id && ! Hash::check($password ?? '', $row->password_hash)) {
                    throw ValidationException::withMessages(['password' => 'Confirme a senha que você criou para a escola.']);
                }
                $user = User::create(['email' => $row->email, 'name' => $row->name, 'password' => $row->password_hash ?? $password]);
            }
            $user->forceFill(['email_verified_at' => $user->email_verified_at ?? now()])->save();
            if ($row->school_id) {
                $school = School::whereNotNull('partner_since')->where('status', 'active')->lockForUpdate()->findOrFail($row->school_id);
                abort_unless(app(SchoolCapabilities::class)->isLicensed($school), 403);
            } else {
                $school = new School(['name' => $row->school_name, 'slug' => $this->address($row->school_name)]);
                $school->forceFill(['partner_since' => now()])->save();
            }
            $user->schools()->syncWithoutDetaching([$school->id]);
            DB::table('partner_registrations')->where('id', $row->id)->update(['used_at' => now(), 'user_id' => $user->id, 'school_id' => $school->id, 'password_hash' => null, 'updated_at' => now()]);
            $this->platform->audit($school->id, 'partner_confirmed', ['user_id' => $user->id, 'invitation' => (bool) $row->invitation]);

            return [$user, $school];
        }, 3);
    }

    public function address(string $name): string
    {
        $base = rtrim(Str::limit(Str::slug($name), 85, ''), '-') ?: 'escola';
        $slug = $base;
        for ($i = 2; in_array($slug, config('eduflow.reserved_slugs'), true) || School::where('slug', $slug)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }
}
