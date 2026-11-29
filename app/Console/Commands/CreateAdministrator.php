<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class CreateAdministrator extends Command
{
    protected $signature = 'eduflow:admin {email} {--name=Administrador}';

    protected $description = 'Cria o superadministrador inicial com senha informada de forma segura.';

    public function handle(): int
    {
        $email = $this->argument('email');
        if (User::where('email', $email)->exists()) {
            $this->error('Já existe um usuário com este e-mail.');

            return self::FAILURE;
        }
        $password = $this->secret('Senha (mínimo de 12 caracteres, letras e números)');
        $data = ['name' => $this->option('name'), 'email' => $email, 'password' => $password];
        $validator = Validator::make($data, ['name' => 'required|string|max:255', 'email' => 'required|email|max:255', 'password' => ['required', Password::min(12)->letters()->numbers()]]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }
        User::create($data + ['is_superadmin' => true, 'status' => 'active']);
        $this->info('Superadministrador criado. Acesse /admin.');

        return self::SUCCESS;
    }
}
