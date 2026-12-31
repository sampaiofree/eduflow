<?php

namespace App\Services;

use Illuminate\Validation\Rule;

class SchoolLogo
{
    public const array DEFAULT_DESIGN = ['palette' => 'blue', 'icon' => 'academic-cap'];

    /** @return array<string, mixed> */
    public static function rules(): array
    {
        return [
            'logo_design' => 'nullable|array:palette,icon|required_array_keys:palette,icon',
            'logo_design.palette' => ['required_with:logo_design', 'string', Rule::in(array_keys(CourseCover::PALETTES))],
            'logo_design.icon' => ['required_with:logo_design', 'string', Rule::in(array_keys(CourseCover::ICONS))],
        ];
    }
}
