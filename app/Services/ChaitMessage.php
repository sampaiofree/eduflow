<?php

namespace App\Services;

use App\Models\School;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

class ChaitMessage
{
    private const string ENROLLMENT = "{disponibilidade} na escola {escola}!\n\n{curso}\n\nEntre com seu WhatsApp em\n{link_acesso}";

    public const array EVENTS = [
        'student.enrollment_added' => [
            'label' => 'Nova matrícula',
            'default' => self::ENROLLMENT."\n\nUse sua senha atual. Se precisar, recupere o acesso aqui\n{link_recuperacao}",
            'required' => ['{curso}', '{link_acesso}', '{link_recuperacao}'],
        ],
        'student.enrolled' => [
            'label' => 'Novo acesso',
            'default' => self::ENROLLMENT."\n\nSua senha temporária é {senha_temporaria}. Ela vale por 24 horas. Ao entrar, crie sua senha pessoal. Não compartilhe sua senha.",
            'required' => ['{curso}', '{link_acesso}', '{senha_temporaria}'],
        ],
        'student.password_reset' => [
            'label' => 'Recuperação de senha',
            'default' => 'Seu código para redefinir a senha é {codigo}. Ele vale por {validade} minutos. Não compartilhe este código. Se você não pediu a troca, ignore esta mensagem.',
            'required' => ['{codigo}', '{validade}'],
        ],
        'lead.registered' => [
            'label' => 'Inscrição gratuita',
            'default' => "Sua inscrição gratuita em {curso} foi confirmada pela escola {escola}.\n\nAcesse o curso aqui\n{link_curso}",
            'required' => ['{curso}', '{link_curso}'],
        ],
        'school.registration_code' => [
            'label' => 'Cadastro de escola',
            'default' => 'Seu código para confirmar o WhatsApp no cadastro da escola no EduFlow é {codigo}. Ele vale por {validade} minutos. Não compartilhe este código. Se você não iniciou o cadastro, ignore esta mensagem.',
            'required' => ['{codigo}', '{validade}'],
            'official' => true,
        ],
        'school.profile_code' => [
            'label' => 'Confirmação de perfil',
            'default' => 'Seu código para confirmar uma alteração no perfil do EduFlow é {codigo}. Ele vale por {validade} minutos. Não compartilhe este código. Se não foi você, ignore a mensagem.',
            'required' => ['{codigo}', '{validade}'],
            'official' => true,
        ],
        'school.credits_approved' => [
            'label' => 'Créditos aprovados',
            'default' => 'Pagamento aprovado. Você receberá {creditos} {unidade_credito}{detalhe_bonus}. Abra o link enviado ao e-mail da compra em até {validade} minutos e confirme a escola que receberá os créditos.',
            'required' => ['{creditos}', '{validade}'],
            'official' => true,
        ],
    ];

    public const array TEST_PAYLOAD = [
        'event' => 'student.password_reset',
        'event_id' => 'simulacao',
        'lead_id' => 123,
        'course_url' => 'https://example.com/escola/curso',
        'courses' => [
            ['enrollment_id' => 123, 'course' => 'Curso de exemplo', 'plan' => 'Plano de exemplo'],
            ['enrollment_id' => 124, 'course' => 'Outro curso', 'plan' => 'Outro plano'],
        ],

        'whatsapp' => 'telefone-ficticio',
        'code' => '000000',
        'expires_in_minutes' => 10,
        'school' => 'Escola de exemplo',
        'student_id' => 123,
        'name' => 'Aluno de exemplo',
        'email' => 'aluno@example.com',
        'course' => 'Curso de exemplo',
        'plan' => 'Plano de exemplo',
        'login_url' => 'https://example.com/aluno/login',
        'temporary_password' => '012345',
        'recovery_url' => 'https://example.com/aluno/esqueci-minha-senha',
        'access_instructions' => 'Use sua senha atual. Se precisar, recupere seu acesso pelo link de recuperação.',
    ];

    public static function creditNotice(School $school, string $eventId, string $name, string $phone, int $credits, int $bonus = 0): array
    {
        $payload = [
            'event' => 'school.credits_approved', 'event_id' => $eventId,
            'school' => $school->name, 'name' => $name, 'whatsapp' => $phone,
            'credits' => $credits, 'bonus_credits' => $bonus, 'expires_in_minutes' => 30,
        ];

        return $payload + ['access_instructions' => self::forEvent($payload)];
    }

    public static function sample(School $school, string $event): array
    {
        if ($event === 'school.credits_approved') {
            return self::creditNotice($school, 'simulacao', 'Responsável de exemplo', 'telefone-ficticio', 10, 2);
        }

        $enrollment = ['school', 'student_id', 'name', 'email', 'course', 'plan', 'login_url'];
        $fields = match ($event) {
            'school.registration_code', 'school.profile_code', 'student.password_reset' => ['code', 'expires_in_minutes'],
            'lead.registered' => ['lead_id', 'school', 'name', 'course', 'course_url'],
            'student.enrolled' => [...$enrollment, 'temporary_password'],
            'student.enrollment_added' => [...$enrollment, 'recovery_url', 'access_instructions'],
            default => throw ValidationException::withMessages(['event' => 'Escolha um evento de teste válido.']),
        };

        return ['event' => $event] + array_intersect_key(self::TEST_PAYLOAD, array_flip(['event_id', 'whatsapp', ...$fields]));
    }

    /** @return array<string, array{label: string, default: string, required: list<string>, official?: bool}> */
    public static function eventsFor(School $school): array
    {
        if (app(SchoolCapabilities::class)->isOfficial($school)) {
            return self::EVENTS;
        }

        return array_filter(self::EVENTS, fn (array $event): bool => ! ($event['official'] ?? false));
    }

    public static function validateTemplate(array $sample, string $template): void
    {
        if (trim($template) === '') {
            throw ValidationException::withMessages(['message' => 'Escreva a mensagem antes de salvar.']);
        }
        if (mb_strlen($template) > 4096) {
            throw ValidationException::withMessages(['message' => 'Use até 4.096 caracteres na mensagem.']);
        }

        $remaining = strtr($template, array_fill_keys(array_keys(self::variables($sample)), ''));
        if (str_contains($remaining, '{') || str_contains($remaining, '}')) {
            throw ValidationException::withMessages(['message' => 'Use apenas as variáveis disponíveis para este evento, com uma chave de cada lado.']);
        }

        $missing = array_filter(self::EVENTS[$sample['event']]['required'], fn (string $variable): bool => ! str_contains($template, $variable));
        if ($missing) {
            throw ValidationException::withMessages(['message' => 'Inclua as variáveis obrigatórias que faltam na mensagem. '.implode(', ', $missing)]);
        }
    }

    public static function forEvent(#[SensitiveParameter] array $payload, array $templates = []): string
    {
        $event = $payload['event'];
        if ($event === 'student.enrolled' && isset($payload['initial_password'])) {
            return strtr(self::ENROLLMENT."\n\nSenha: {senha}\nVocê já pode estudar. Se quiser, altere a senha na área do aluno. Não compartilhe sua senha.", self::variables($payload));
        }

        return strtr($templates[$event] ?? self::EVENTS[$event]['default'], self::variables($payload));
    }

    /** @return array<string, string> */
    public static function variables(#[SensitiveParameter] array $payload): array
    {
        $recipient = ['{nome}' => $payload['name'] ?? '', '{escola}' => $payload['school'] ?? ''];

        return match ($payload['event']) {
            'student.password_reset', 'school.registration_code', 'school.profile_code' => [
                '{codigo}' => $payload['code'], '{validade}' => (string) $payload['expires_in_minutes'],
            ],
            'lead.registered' => $recipient + [
                '{curso}' => $payload['course'], '{link_curso}' => $payload['course_url'],
            ],
            'student.enrolled', 'student.enrollment_added' => $recipient + self::enrollmentVariables($payload),
            'school.credits_approved' => $recipient + [
                '{creditos}' => (string) $payload['credits'],
                '{unidade_credito}' => $payload['credits'] === 1 ? 'crédito' : 'créditos',
                '{bonus}' => (string) $payload['bonus_credits'],
                '{detalhe_bonus}' => $payload['bonus_credits'] > 0 ? ' no total, incluindo '.$payload['bonus_credits'].' de bônus' : '',
                '{validade}' => (string) $payload['expires_in_minutes'],
            ],
        };
    }

    private static function enrollmentVariables(#[SensitiveParameter] array $payload): array
    {
        $courses = $payload['courses'] ?? [$payload];

        return [
            '{curso}' => implode("\n", array_column($courses, 'course')),
            '{plano}' => implode("\n", array_column($courses, 'plan')),
            '{disponibilidade}' => count($courses) > 1 ? 'Seus cursos estão disponíveis' : 'Seu curso está disponível',
            '{link_acesso}' => $payload['login_url'],
        ] + ($payload['event'] === 'student.enrolled'
            ? (isset($payload['initial_password']) ? ['{senha}' => $payload['initial_password']] : ['{senha_temporaria}' => $payload['temporary_password']])
            : ['{link_recuperacao}' => $payload['recovery_url']]);
    }
}
