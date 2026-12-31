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
use stdClass;

class PartnerRegistration
{
    public function __construct(private PartnerPlatform $platform, private LicensingSettings $settings, private PartnerRegistrationCodes $codes) {}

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
        $whatsapp = ! $invitation && ! $autoConfirm ? app(CourseAccess::class)->whatsapp($data['whatsapp']) : null;
        $schoolName = $school?->name ?? $data['school_name'];
        $registration = [
            'id' => (string) Str::uuid(), 'email' => $email, 'name' => $user?->name ?? $data['name'], 'user_id' => $user?->id,
            'password_hash' => ! $user && ! $invitation ? Hash::make($data['password']) : null,
            'school_name' => $schoolName, 'school_id' => $school?->id,
            'invitation' => $invitation, 'whatsapp' => $whatsapp, 'created_at' => now(), 'updated_at' => now(),
        ];
        if ($whatsapp !== null) {
            $this->codes->start($registration);

            return null;
        }

        $token = Str::random(64);
        $registration['token_hash'] = hash('sha256', $token);
        $registration['expires_at'] = now()->addMinutes(30);
        if ($autoConfirm) {
            return DB::transaction(function () use ($registration, $token, $user, $data): array {
                DB::table('partner_registrations')->insert($registration);

                return $this->confirm($token, $user, $data['password'] ?? null);
            }, 3);
        }

        $sender = $this->confirmationSender($email);
        DB::table('partner_registrations')->insert($registration);
        $this->sendConfirmation($sender, $token, $email, $schoolName);

        return null;
    }

    public function resend(string $id): void
    {
        $row = DB::table('partner_registrations')->where('invitation', true)->find($id);
        abort_unless($row && ! $row->used_at && ! $row->revoked_at, 404);
        abort_unless(auth()->user()?->is_superadmin, 403);
        app(LicensingContext::class)->creditProducer();
        $this->validateInvitation($row->email, $row->school_id ? School::findOrFail($row->school_id) : null);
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
        if ($school && $recipient?->schools()->whereKeyNot($school)->exists()) {
            throw ValidationException::withMessages(['invite.email' => 'Este administrador já está vinculado a outra escola.']);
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
        return DB::table('partner_registrations')->where('invitation', true)->where('token_hash', hash('sha256', $token))->whereNull('revoked_at')->whereNull('used_at')->firstOrFail();
    }

    /** @return array{User, School} */
    public function confirm(#[\SensitiveParameter] string $token, ?User $actor, #[\SensitiveParameter] ?string $password): array
    {
        return DB::transaction(function () use ($token, $actor, $password): array {
            $mode = $this->platform->options(true)['mode'];
            $row = DB::table('partner_registrations')->whereNull('whatsapp')->where('token_hash', hash('sha256', $token))
                ->whereNull('used_at')->whereNull('revoked_at')->where('expires_at', '>', now())->lockForUpdate()->firstOrFail();
            abort_unless($row->invitation || $this->platform->autoConfirmRegistration(), 404);

            return $this->activate($row, $mode, $actor, $password);
        }, 3);
    }

    /** @return array{User, School}|null */
    public function verifyCode(#[\SensitiveParameter] string $code, ?User $actor): ?array
    {
        $result = DB::transaction(function () use ($code, $actor): array|stdClass|false {
            $mode = $this->platform->options(true)['mode'];
            $row = $this->codes->current(lock: true);
            if (! $this->codes->matches($row, $code)) {
                return false;
            }
            if ($row->email_verified_at !== null) {
                return $this->activate($row, $mode, $actor, null);
            }

            $row->email_verified_at = now();
            $row->token_hash = hash('sha256', Str::random(64));
            DB::table('partner_registrations')->where('id', $row->id)->update([
                'email_verified_at' => $row->email_verified_at, 'token_hash' => $row->token_hash,
                'expires_at' => now(), 'code_attempts' => 0, 'updated_at' => now(),
            ]);

            return $row;
        }, 3);

        if ($result === false) {
            throw ValidationException::withMessages(['code' => 'Código incorreto. Confira os seis dígitos e tente novamente.']);
        }
        if ($result instanceof stdClass) {
            $this->codes->send($result, $code);

            return null;
        }

        return $result;
    }

    /** @return array{User, School} */
    private function activate(stdClass $row, string $mode, ?User $actor, #[\SensitiveParameter] ?string $password): array
    {
        abort_unless($this->settings->enabled() && $this->settings->allowsBuyer($row->email) && ($row->invitation ? ($mode !== 'admin' || $row->school_id) : $mode === 'public'), 403);
        $user = User::where('email', $row->email)->lockForUpdate()->first();
        if ($user) {
            abort_unless($actor?->is($user) && $user->status === 'active' && ! $user->is_superadmin && ($row->invitation || (int) $row->user_id === $user->id), 403);
            abort_if(! $row->school_id && $user->schools()->exists(), 409);
            abort_if($row->school_id && $user->schools()->whereKeyNot($row->school_id)->lockForUpdate()->exists(), 409, 'Este administrador já está vinculado a outra escola.');
        } else {
            abort_if($actor || $row->user_id, 403);
            if ($row->invitation) {
                validator(['password' => $password], ['password' => ['required', Password::min(12)->letters()->numbers()]])->validate();
            }
            $user = User::create(['email' => $row->email, 'name' => $row->name, 'password' => $row->password_hash ?? $password]);
        }
        if ($row->whatsapp !== null) {
            $user->forceFill(['whatsapp' => $row->whatsapp, 'whatsapp_verified_at' => now()])->save();
        }
        if ($row->school_id) {
            $school = School::whereNotNull('partner_since')->where('status', 'active')->lockForUpdate()->findOrFail($row->school_id);
            abort_unless(app(SchoolCapabilities::class)->isLicensed($school), 403);
            $this->linkSchool($user, $school, true);
        } else {
            $school = $this->createSchool($user, $row->school_name, (bool) $row->invitation);
        }
        DB::table('partner_registrations')->where('id', $row->id)->update(['used_at' => now(), 'user_id' => $user->id, 'school_id' => $school->id, 'password_hash' => null, 'updated_at' => now()]);

        return [$user, $school];
    }

    public function canRegisterFromPurchase(stdClass $order, string $email, ?User $user, bool $lock = false): bool
    {
        return $order->source === 'paid' && ! $order->verified_at
            && (! $user || ($user->status === 'active' && ! $user->is_superadmin && ! $user->schools()->exists()))
            && $this->settings->allowsBuyer($email) && $this->platform->registrationAvailable($lock)
            && $order->producer_school_id === app(SchoolCapabilities::class)->officialSchoolId();
    }

    /** @param array{name: string, email: string} $buyer */
    public function registerFromPurchase(stdClass $order, array $buyer, ?User $user, #[\SensitiveParameter] array $input): User
    {
        abort_unless($this->canRegisterFromPurchase($order, $buyer['email'], $user, lock: true), 403);
        abort_if(isset($input['school_id']), 403);
        $data = validator($input, [
            'school_name' => 'required|string|max:255',
            ...($user ? [] : ['password' => ['required', 'string', 'max:72', 'confirmed', Password::defaults()]]),
        ], [], ['school_name' => 'nome da escola'])->validate();

        $user ??= User::create(['name' => $buyer['name'], 'email' => $buyer['email'], 'password' => $data['password']]);
        $this->createSchool($user, $data['school_name'], false);

        return $user;
    }

    private function createSchool(User $user, string $name, bool $invitation): School
    {
        $school = new School(['name' => $name, 'slug' => $this->address($name)]);
        $school->forceFill(['partner_since' => now()])->save();
        $this->linkSchool($user, $school, $invitation);

        return $school;
    }

    private function linkSchool(User $user, School $school, bool $invitation): void
    {
        $user->forceFill(['email_verified_at' => $user->email_verified_at ?? now()])->save();
        $user->schools()->syncWithoutDetaching([$school->id]);
        $this->platform->audit($school->id, 'partner_confirmed', ['user_id' => $user->id, 'invitation' => $invitation]);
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
