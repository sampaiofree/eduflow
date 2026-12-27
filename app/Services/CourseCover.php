<?php

namespace App\Services;

use App\Models\Course;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

class CourseCover
{
    public const array DEFAULT_DESIGN = ['version' => 1, 'palette' => 'blue', 'icon' => 'book-open', 'category' => null];

    public const array PALETTES = [
        'blue' => 'Azul',
        'emerald' => 'Verde-esmeralda',
        'purple' => 'Roxo',
        'orange' => 'Laranja',
        'pink' => 'Rosa',
        'teal' => 'Turquesa',
        'red' => 'Vermelho',
        'graphite' => 'Grafite',
    ];

    public const array ICONS = [
        'book-open' => 'Leitura',
        'academic-cap' => 'Educação',
        'language' => 'Idiomas',
        'pencil-square' => 'Redação',
        'computer-desktop' => 'Informática',
        'table-cells' => 'Planilhas',
        'code-bracket' => 'Programação',
        'cpu-chip' => 'Tecnologia',
        'briefcase' => 'Administração',
        'calculator' => 'Contabilidade',
        'banknotes' => 'Finanças',
        'chart-bar' => 'Análise de dados',
        'megaphone' => 'Marketing',
        'shopping-cart' => 'Vendas',
        'chat-bubble-left-right' => 'Atendimento',
        'user-group' => 'Gestão de pessoas',
        'cube' => 'Estoque',
        'truck' => 'Logística',
        'wrench-screwdriver' => 'Manutenção',
        'shield-check' => 'Segurança',
        'heart' => 'Saúde',
        'paint-brush' => 'Design',
        'camera' => 'Fotografia',
        'musical-note' => 'Música',
    ];

    /** @return array<string, mixed> */
    public static function rules(): array
    {
        return [
            'cover_design' => 'nullable|array:version,palette,icon,category|required_array_keys:version,palette,icon',
            'cover_design.version' => 'required_with:cover_design|integer|in:1',
            'cover_design.palette' => ['required_with:cover_design', 'string', Rule::in(array_keys(self::PALETTES))],
            'cover_design.icon' => ['required_with:cover_design', 'string', Rule::in(array_keys(self::ICONS))],
            'cover_design.category' => 'nullable|string|max:32',
        ];
    }

    public static function summary(int $lessons, int $modules): string
    {
        return implode('  /  ', array_filter([
            $lessons ? $lessons.($lessons === 1 ? ' aula' : ' aulas') : null,
            $modules ? $modules.($modules === 1 ? ' módulo' : ' módulos') : null,
        ]));
    }

    public static function editorSummary(Course $course): string
    {
        $counts = $course->contents()
            ->selectRaw("COUNT(CASE WHEN type = 'video' THEN 1 END) AS lessons, COUNT(DISTINCT module_id) AS modules")
            ->toBase()->first();

        return self::summary($counts->lessons, $counts->modules);
    }

    public static function contentSummary(Collection $contents): string
    {
        return self::summary(
            $contents->where('type', 'video')->count(),
            $contents->pluck('module_id')->filter()->unique()->count(),
        );
    }
}
