<?php

namespace App\Services;

use App\Models\School;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

class SchoolIntegrationSettings
{
    public const array SMTP_FIELDS = [
        'smtp_enabled', 'smtp_host', 'smtp_port', 'smtp_encryption', 'smtp_username', 'mail_from_address', 'mail_from_name',
    ];

    private const array SMTP_CREDENTIAL_SCOPE = ['smtp_host', 'smtp_port', 'smtp_encryption', 'smtp_username'];

    public function saveSmtp(School $school, array $input, #[SensitiveParameter] ?string $password): School
    {
        return DB::transaction(function () use ($school, $input, $password): School {
            $current = School::query()->lockForUpdate()->findOrFail($school->id);
            $password = $password === '' ? null : $password;
            $hasPassword = $current->getRawOriginal('smtp_password') !== null;
            $data = $this->validateSmtp(
                Arr::only($input, self::SMTP_FIELDS) + ['smtp_password' => $password ?? ($hasPassword ? 'saved' : null)],
                (bool) ($input['smtp_enabled'] ?? false),
            );

            $current->forceFill($data);
            if ($hasPassword && $password === null && $current->isDirty(self::SMTP_CREDENTIAL_SCOPE)) {
                throw ValidationException::withMessages(['smtp_password' => 'Informe a senha ao alterar o servidor, a porta, a segurança da conexão ou o usuário.']);
            }
            if ($password !== null) {
                $current->smtp_password = $password;
            }
            $current->save();

            return $current;
        });
    }

    public function saveChait(School $school, bool $enabled, #[SensitiveParameter] ?string $url): School
    {
        return DB::transaction(function () use ($school, $enabled, $url): School {
            $current = School::query()->lockForUpdate()->findOrFail($school->id);
            $url = trim($url ?? '');
            if ($url !== '') {
                $this->chaitHost($url);
                $current->chait_webhook_url = $url;
            }
            if ($enabled && $current->chait_webhook_url === null) {
                throw ValidationException::withMessages(['chait_webhook_url' => 'Informe a URL do webhook para ativar a integração.']);
            }
            $current->chait_enabled = $enabled;
            $current->save();

            return $current;
        });
    }

    public function saveChaitMessage(School $school, string $event, string $template): School
    {
        abort_unless(isset(ChaitMessage::eventsFor($school)[$event]), 403);
        $sample = ChaitMessage::sample($school, $event);
        ChaitMessage::validateTemplate($sample, $template);

        return DB::transaction(function () use ($school, $event, $template): School {
            $current = School::query()->lockForUpdate()->findOrFail($school->id);
            $messages = $current->chait_messages ?? [];
            if ($template === ChaitMessage::EVENTS[$event]['default']) {
                unset($messages[$event]);
            } else {
                $messages[$event] = $template;
            }
            $current->chait_messages = $messages ?: null;
            $current->save();

            return $current;
        });
    }

    public function validateSmtp(#[SensitiveParameter] array $input, bool $complete): array
    {
        foreach (['smtp_host', 'smtp_username', 'mail_from_address', 'mail_from_name'] as $field) {
            if (is_string($input[$field] ?? null)) {
                $input[$field] = trim($input[$field]);
            }
        }
        foreach (self::SMTP_FIELDS as $field) {
            if (($input[$field] ?? null) === '') {
                $input[$field] = null;
            }
        }
        $required = $complete ? 'required' : 'nullable';

        $data = Validator::make($input, [
            'smtp_enabled' => ['required', 'boolean'],
            'smtp_host' => [$required, 'string', 'max:253', function (string $attribute, mixed $value, Closure $fail): void {
                if (! $this->isHostname($value)) {
                    $fail('Informe o nome do servidor SMTP, sem protocolo ou caminho.');
                }
            }],
            'smtp_port' => [$required, 'integer', 'between:1,65535'],
            'smtp_encryption' => [$required, Rule::in(['tls', 'starttls'])],
            'smtp_username' => [$required, 'string', 'max:255'],
            'smtp_password' => [$required, 'string', 'max:1024'],
            'mail_from_address' => [$required, 'email:rfc', 'max:255'],
            'mail_from_name' => [$required, 'string', 'max:255', 'not_regex:/[\\r\\n]/'],
        ], [], [
            'smtp_enabled' => 'ativação de e-mail',
            'smtp_host' => 'servidor SMTP',
            'smtp_port' => 'porta SMTP',
            'smtp_encryption' => 'segurança da conexão',
            'smtp_username' => 'usuário SMTP',
            'smtp_password' => 'senha SMTP',
            'mail_from_address' => 'e-mail do remetente',
            'mail_from_name' => 'nome do remetente',
        ])->validate();

        unset($data['smtp_password']);
        if (isset($data['smtp_host'])) {
            $data['smtp_host'] = strtolower($data['smtp_host']);
        }

        return $data;
    }

    public function chaitHost(#[SensitiveParameter] ?string $url): string
    {
        if ($url === null || ! preg_match('~\Ahttps://(?<host>[a-zA-Z0-9.-]+)(?::443)?/webhooks/[a-f0-9]{64}\z~', $url, $matches)
            || ! $this->isHostname($matches['host'])) {
            throw ValidationException::withMessages(['chait_webhook_url' => 'Informe a URL HTTPS do webhook externo do Chait.']);
        }

        return strtolower($matches['host']);
    }

    private function isHostname(mixed $host): bool
    {
        return is_string($host) && str_contains($host, '.') && ! str_ends_with($host, '.')
            && filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false
            && filter_var($host, FILTER_VALIDATE_IP) === false;
    }
}
