<?php

namespace App\Services;

use Illuminate\Support\Str;

class PageTextDefaults
{
    public const array SCHOOL = [
        'title' => 'Aprenda no seu ritmo, de onde estiver.',
        'description' => 'Escolha o que você quer aprender. Conheça os cursos, veja o que cada um oferece e encontre uma opção que combine com seus objetivos.',
    ];

    public const array HIGHLIGHTS = [
        ['title' => 'Estude pelo celular', 'description' => 'Acesse os cursos pelo navegador do celular ou do computador, com conexão à internet.'],
        ['title' => 'Organize seus horários', 'description' => 'Reserve um momento do dia para estudar e avance no seu ritmo.'],
        ['title' => 'Volte de onde parou', 'description' => 'Entre na área do aluno para encontrar seus cursos e continuar estudando.'],
    ];

    public const array FAQ = [
        ['question' => 'Como faço minha matrícula?', 'answer' => 'Abra o curso que deseja fazer e confira as opções de acesso. Escolha a que melhor atende você e siga as instruções na tela.'],
        ['question' => 'Posso estudar pelo celular?', 'answer' => 'Sim. Abra a página da escola no navegador do celular ou do computador com acesso à internet.'],
        ['question' => 'Como sei o que está incluído no curso?', 'answer' => 'Na página do curso, confira os conteúdos e o que está incluído em cada plano antes de escolher.'],
        ['question' => 'O curso tem certificado?', 'answer' => 'A disponibilidade do certificado e a carga horária dependem do curso e do plano. Confira essas informações antes de fazer a matrícula.'],
        ['question' => 'Já tenho matrícula. Onde encontro meus cursos?', 'answer' => 'Na página da escola, toque em **Entrar como aluno** ou **Já sou aluno** e use os dados da sua matrícula. Se esqueceu a senha, use a opção de recuperação na tela de entrada.'],
    ];

    public const array TESTIMONIALS = [
        ['name' => 'Exemplo 1', 'text' => 'Consegui estudar pelo celular nos intervalos do trabalho. Assim ficou mais fácil manter uma rotina de estudos.', 'authorized' => false],
        ['name' => 'Exemplo 2', 'text' => 'Eu estava começando do zero. Gostei de poder voltar ao conteúdo e revisar o que ainda não tinha entendido.', 'authorized' => false],
        ['name' => 'Exemplo 3', 'text' => 'O que mais gostei foi conseguir usar no dia a dia o que aprendi no curso.', 'authorized' => false],
    ];

    public const string PLAN_DESCRIPTION = 'Confira o que cada plano inclui e como fazer sua matrícula.';

    public const string SHORT_DESCRIPTION = 'Estude online, no seu ritmo. Confira os conteúdos e escolha como começar.';

    public const array PRESENTATION = [
        'presentation_description' => 'Quer aprender algo novo ou retomar os estudos? Conheça os temas do curso, confira os materiais disponíveis e escolha a melhor opção de acesso para você.',
        'learning_description' => 'Comece pelos primeiros tópicos e avance aos poucos. A cada etapa, pense em como aplicar o que aprendeu em uma situação do seu dia a dia.',
    ];

    public const array BENEFITS = [
        'Entender os principais conceitos do curso.',
        'Identificar situações em que você pode usar o que aprendeu.',
        'Revisar os pontos em que ainda tem dúvidas e planejar seus próximos passos.',
    ];

    /**
     * @return array{description?: string, presentation_description?: string, learning_description: string, presentation_benefits: list<string>, presentation_testimonials: list<array{name: string, text: string, authorized: bool}>}
     */
    public static function course(?string $description, ?string $presentation = null): array
    {
        $defaults = [
            'learning_description' => self::PRESENTATION['learning_description'],
            'presentation_benefits' => self::BENEFITS,
            'presentation_testimonials' => self::TESTIMONIALS,
        ];

        if (blank($presentation) && (blank($description) || $description === self::SHORT_DESCRIPTION)) {
            $defaults['description'] = self::SHORT_DESCRIPTION;
            $defaults['presentation_description'] = self::PRESENTATION['presentation_description'];
        }

        return $defaults;
    }

    /** @param array{name?: ?string, text?: ?string} $review */
    public static function isExample(array $review): bool
    {
        foreach (self::TESTIMONIALS as $example) {
            foreach (['name', 'text'] as $key) {
                if (Str::lower(Str::squish($review[$key] ?? '')) === Str::lower($example[$key])) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @param array{name: string, text: string, authorized: bool|int|string} $review */
    public static function canPublish(array $review): bool
    {
        return in_array($review['authorized'] ?? false, [true, 1, '1'], true) && ! self::isExample($review);
    }
}
