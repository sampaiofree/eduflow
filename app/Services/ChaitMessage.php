<?php

namespace App\Services;

use SensitiveParameter;

class ChaitMessage
{
    public static function forEvent(#[SensitiveParameter] array $payload): string
    {
        return match ($payload['event']) {
            'lead.registered' => "Sua inscrição gratuita em {$payload['course']} foi confirmada pela escola {$payload['school']}.\n\nAcesse o curso aqui\n{$payload['course_url']}",
            'student.enrolled', 'student.enrollment_added' => self::enrollment($payload),
            'student.password_reset' => "Seu código para redefinir a senha é {$payload['code']}. Ele vale por {$payload['expires_in_minutes']} minutos. Não compartilhe este código. Se você não pediu a troca, ignore esta mensagem.",
            'school.registration_code' => "Seu código para confirmar o WhatsApp no cadastro da escola no EduFlow é {$payload['code']}. Ele vale por {$payload['expires_in_minutes']} minutos. Não compartilhe este código. Se você não iniciou o cadastro, ignore esta mensagem.",
            'school.credits_approved' => $payload['access_instructions'],
        };
    }

    private static function enrollment(#[SensitiveParameter] array $payload): string
    {
        $courses = array_column($payload['courses'] ?? [$payload], 'course');
        $title = count($courses) > 1 ? 'Seus cursos estão disponíveis' : 'Seu curso está disponível';
        $message = "{$title} na escola {$payload['school']}!\n\n".implode("\n", $courses)."\n\nEntre com seu WhatsApp em\n{$payload['login_url']}";

        if (isset($payload['temporary_password'])) {
            return $message."\n\nSua senha temporária é {$payload['temporary_password']}. Ela vale por 24 horas. Ao entrar, crie sua senha pessoal. Não compartilhe sua senha.";
        }

        return $message."\n\nUse sua senha atual. Se precisar, recupere o acesso aqui\n{$payload['recovery_url']}";
    }
}
