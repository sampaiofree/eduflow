<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password as PasswordBroker;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class CreateAdministrator extends Command
{
    protected $signature = 'eduflow:admin {email} {--name=Administrador} {--reset-password : Redefinir a senha de um superadministrador ativo}';

    protected $description = 'Cria um superadministrador ou redefine sua senha pelo console.';

    public function handle(): int
    {
        $email = trim($this->argument('email'));
        $reset = $this->option('reset-password');
        $user = User::where('email', $email)->first();

        if ($reset && ! $user) {
            $this->error('E-mail não encontrado. Confira a base de dados e o endereço informado.');

            return self::FAILURE;
        }
        if ($reset && (! $user->is_superadmin || $user->status !== 'active')) {
            $this->error('A conta existe, mas não é de um superadministrador ativo.');

            return self::FAILURE;
        }
        if (! $reset && $user) {
            $this->error('Já existe um usuário com este e-mail.');

            return self::FAILURE;
        }

        $data = ['password' => $this->secret('Senha (mínimo de 8 caracteres, letras e números)', false)];
        $rules = ['password' => ['required', Password::defaults()]];
        if ($reset) {
            $data['password_confirmation'] = $this->secret('Confirme a nova senha', false);
            $rules['password'][] = 'confirmed';
        } else {
            $data += ['name' => $this->option('name'), 'email' => $email];
            $rules += ['name' => 'required|string|max:255', 'email' => 'required|email|max:255'];
        }

        $validator = Validator::make($data, $rules, ['password.confirmed' => 'A confirmação da senha não confere.']);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        if ($reset) {
            return $this->resetPassword($user, $data['password']);
        }

        User::create($data + ['is_superadmin' => true, 'status' => 'active']);
        $this->info('Superadministrador criado. Acesse /admin.');

        return self::SUCCESS;
    }

    private function resetPassword(User $user, #[\SensitiveParameter] string $password): int
    {
        $administrator = DB::transaction(function () use ($user, $password): ?User {
            $administrator = User::whereKey($user->id)->where('email', $user->email)
                ->where('is_superadmin', true)->where('status', 'active')->lockForUpdate()->first();
            if (! $administrator) {
                return null;
            }

            $administrator->password = $password;
            $administrator->setRememberToken(Str::random(60));
            $administrator->save();
            PasswordBroker::broker('users')->deleteToken($administrator);

            return $administrator;
        });

        if (! $administrator) {
            $this->error('A conta mudou durante a operação. A senha não foi alterada.');

            return self::FAILURE;
        }

        event(new PasswordReset($administrator));
        $this->info('Senha redefinida. Acesse /admin com a nova senha.');

        return self::SUCCESS;
    }
}
