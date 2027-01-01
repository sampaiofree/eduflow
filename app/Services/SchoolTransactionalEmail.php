<?php

namespace App\Services;

use App\Models\Enrollment;
use App\Models\School;
use Illuminate\Support\Str;
use SensitiveParameter;

class SchoolTransactionalEmail
{
    public function __construct(private BrandColor $colors) {}

    public function enrollment(SchoolIntegrationConnections $connections, School $school, Enrollment $enrollment, #[SensitiveParameter] ?string $password): void
    {
        $firstAccess = $password !== null;
        $temporary = $firstAccess && $enrollment->lead->must_change_password;
        $courses = isset($enrollment->delivery['email']['enrollment_ids']) ? $enrollment->noticeEnrollments()->map(fn (Enrollment $item): array => [
            'course' => $item->course->title, 'plan' => $item->plan->name,
        ])->all() : null;
        $multipleCourses = count($courses ?? []) > 1;
        $firstName = Str::of($enrollment->lead->name ?? '')->trim()->explode(' ')->first();
        $this->send($connections, $school, $enrollment->lead->email, [
            'subject' => $multipleCourses ? 'Seus cursos estão liberados! Veja como entrar' : ($firstAccess ? 'Seu curso está liberado! Veja como entrar' : 'Você tem um novo curso para estudar!'),
            'preheader' => $multipleCourses ? "Seus cursos já estão em Meus Cursos, na {$school->name}." : ($firstAccess ? "Veja sua senha e como começar a estudar na {$school->name}." : "Seu novo curso já está em Meus Cursos, na {$school->name}."),
            'title' => $multipleCourses ? 'Seus cursos estão liberados!' : ($firstAccess ? 'Seu curso está liberado!' : 'Seu novo curso está liberado!'),
            'greeting' => $firstName ? "Olá, {$firstName}!" : 'Olá!',
            'intro' => $multipleCourses ? 'Suas matrículas foram confirmadas. Você já pode começar a estudar os cursos abaixo.' : ($firstAccess ? 'Sua matrícula foi confirmada. Você já pode começar a estudar.' : 'Você já pode estudar seu novo curso.'),
            'course' => $enrollment->course->title,
            'plan' => $enrollment->plan->name,
            'courses' => $courses,
            'action' => $firstAccess ? 'ENTRAR NO MEU CURSO' : 'VER MEUS CURSOS',
            'url' => $this->url($school, $firstAccess ? 'login' : 'courses'),
            'stepsTitle' => $firstAccess ? 'Como entrar no seu curso?' : 'Como começar?',
            'steps' => $firstAccess ? [
                'Toque no botão “Entrar no meu curso”.',
                $temporary ? 'Digite seu e-mail e sua senha temporária, mostrados abaixo.' : 'Entre com o e-mail e a senha abaixo.',
                $temporary ? 'Crie uma nova senha quando a página pedir. Depois, toque em “Meus Cursos” ou escolha seu curso na lista.' : 'Escolha o curso em “Meus Cursos”. Se quiser, altere a senha na área do aluno.',
            ] : [
                'Toque no botão acima.',
                'Se a página pedir, digite seu e-mail e a senha que você já usa.',
                'Escolha o novo curso na lista de cursos.',
            ],
            'email' => $enrollment->lead->email,
            'password' => $password,
            'passwordLabel' => $temporary ? 'Senha temporária' : 'Senha',
            'warning' => $firstAccess ? ($temporary ? 'Sua senha temporária vale por 24 horas a partir da criação. ' : '').'Não envie sua senha para ninguém. Se não funcionar, toque em “Esqueci minha senha” na página de entrada.' : null,
            'note' => $firstAccess ? null : 'Use sua senha atual. Se precisar, recupere o acesso em '.$this->url($school, 'recover'),
            'helpTitle' => $firstAccess ? 'Não conseguiu entrar?' : 'Precisa de ajuda?',
        ], student: true);
    }

    public function partnerRegistration(SchoolIntegrationConnections $connections, School $school, string $recipient, #[SensitiveParameter] string $code): void
    {
        $this->send($connections, $school, $recipient, [
            'subject' => 'Confirme seu e-mail no EduFlow',
            'preheader' => 'Use o código para continuar o cadastro da escola.',
            'title' => 'Confirme seu e-mail',
            'intro' => 'Digite o código abaixo na tela de cadastro da escola. Depois, você receberá outro código pelo WhatsApp.',
            'code' => $code,
            'warning' => 'O código vale por 10 minutos. Não compartilhe este código.',
            'note' => 'Se você não iniciou o cadastro, ignore esta mensagem.',
        ]);
    }

    public function profileCode(SchoolIntegrationConnections $connections, School $school, string $recipient, #[SensitiveParameter] string $code): void
    {
        $this->send($connections, $school, $recipient, [
            'subject' => 'Confirme a alteração do seu perfil no EduFlow',
            'preheader' => 'Use este código para confirmar seu e-mail.',
            'title' => 'Confirme seu e-mail',
            'intro' => 'Digite este código na tela do seu perfil no EduFlow.',
            'code' => $code,
            'warning' => 'O código vale por 10 minutos. Não compartilhe este código.',
            'note' => 'Se você não pediu uma alteração no perfil, ignore esta mensagem.',
        ]);
    }

    public function recovery(SchoolIntegrationConnections $connections, School $school, string $recipient, #[SensitiveParameter] string $code): void
    {
        $this->send($connections, $school, $recipient, [
            'subject' => "Seu código para criar uma nova senha — {$school->name}",
            'preheader' => 'Use o código deste e-mail para escolher outra senha.',
            'title' => 'Vamos criar uma nova senha?',
            'greeting' => 'Olá!',
            'intro' => 'Você pediu para trocar a senha da sua conta. Use o código abaixo.',
            'code' => $code,
            'action' => 'CRIAR NOVA SENHA',
            'url' => $this->url($school, 'reset'),
            'stepsTitle' => 'Como fazer?',
            'steps' => [
                'Toque no botão acima (ou volte à página onde pediu o código).',
                'Digite seu e-mail ou WhatsApp e o código de seis números.',
                'Escolha uma nova senha, digite-a novamente e toque em “Redefinir senha”.',
            ],
            'warning' => 'O código vale por 10 minutos a partir da solicitação. Se vencer, peça outro código. Não envie este código para ninguém.',
            'note' => 'Não pediu para trocar a senha? Pode ignorar este e-mail.',
            'helpTitle' => 'Precisa de ajuda?',
        ], student: true);
    }

    public function licensingClaim(SchoolIntegrationConnections $connections, School $school, string $recipient, #[SensitiveParameter] string $url, int $credits = 0, int $bonus = 0): void
    {
        if ($credits > 0) {
            $quantity = $credits === 1 ? '1 crédito global' : number_format($credits, 0, ',', '.').' créditos globais';
            if ($bonus > 0) {
                $quantity .= ' ('.($credits - $bonus).' + '.$bonus.' de bônus)';
            }
            $this->send($connections, $school, $recipient, [
                'subject' => 'Ative seus créditos globais — '.$school->name,
                'preheader' => 'Pagamento aprovado. Confirme a escola que receberá o saldo.',
                'title' => 'Pagamento aprovado',
                'intro' => "Sua compra de {$quantity} foi aprovada. Abra o link para confirmar a escola que receberá o saldo. Se já tiver conta, entre com o e-mail da compra. Se o cadastro estiver aberto, você também poderá criar sua primeira escola.",
                'action' => 'ATIVAR CRÉDITOS', 'url' => $url,
                'warning' => 'Este link vale por 30 minutos. Se expirar, abra o link para solicitar outro.',
                'note' => 'Depois da confirmação, consulte o saldo e o extrato em Financeiro → Créditos.',
            ]);

            return;
        }

        $this->send($connections, $school, $recipient, [
            'subject' => 'Ative sua licença — '.$school->name,
            'preheader' => 'Seus créditos aguardam a confirmação da sua conta.',
            'title' => 'Ative sua licença',
            'intro' => 'Confirme sua conta e escolha a escola em que deseja usar seus créditos.',
            'action' => 'ATIVAR MINHA LICENÇA',
            'url' => $url,
            'warning' => 'Este convite vale por 30 minutos.',
            'note' => 'Se não solicitou o benefício, ignore este e-mail.',
        ]);
    }

    public function smtpTest(SchoolIntegrationConnections $connections, School $school, string $recipient): void
    {
        $this->send($connections, $school, $recipient, [
            'subject' => "Teste de e-mail — {$school->name}",
            'preheader' => 'Confira o envio com a configuração de e-mail da sua escola.',
            'title' => 'Seu e-mail de teste chegou!',
            'intro' => "Se você recebeu esta mensagem, o EduFlow conseguiu enviar um e-mail usando a configuração SMTP da {$school->name}.",
            'note' => 'Este é um teste. Nenhum aluno foi matriculado e nenhuma senha foi criada.',
            'footer' => 'Teste de configuração',
        ]);
    }

    private function url(School $school, string $route): string
    {
        return rtrim(config('app.url'), '/').route('student.'.$route, $school->slug, absolute: false);
    }

    /** @param array{subject: string, preheader: string, title: string, intro: string, greeting?: string, course?: string, plan?: string, action?: string, url?: string, stepsTitle?: string, steps?: list<string>, email?: string, password?: ?string, code?: string, warning?: ?string, note?: ?string, helpTitle?: string, footer?: string} $content */
    private function send(SchoolIntegrationConnections $connections, School $school, string $recipient, #[SensitiveParameter] array $content, bool $student = false): void
    {
        $data = $content + [
            'school' => $school,
            'primaryForeground' => $this->colors->foreground($school->primary_color),
            'ctaForeground' => $this->colors->foreground($school->cta_color),
            'brandInk' => $this->colors->onSurface($school->primary_color),
            'logoUrl' => $school->logo_path && ! $school->logo_design ? $this->url($school, 'logo') : null,
            'helpUrl' => isset($content['helpTitle']) && preg_match('/\A[1-9][0-9]{9,14}\z/', $school->supportWhatsapp() ?? '')
                ? 'https://wa.me/'.$school->supportWhatsapp().'?text='.rawurlencode('Olá! Preciso de ajuda para entrar no meu curso.') : null,
            'footer' => 'Equipe de atendimento',
        ];

        $connections->sendEmail(
            $student ? app(PartnerPlatform::class)->transport($school) : $school, $recipient, $content['subject'],
            html_entity_decode(view('emails.text.school', $data)->render(), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            view('emails.school', $data)->render(),
        );
    }
}
