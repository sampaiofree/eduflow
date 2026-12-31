<?php

namespace App\Services;

class SchoolBanners
{
    public const array OPTIONS = [
        'estudos' => 'Estudando em casa',
        'biblioteca' => 'Na biblioteca',
        'celular' => 'Aula pelo celular',
        'escritorio' => 'No escritório',
    ];

    public static function filename(string $key): string
    {
        return 'escola-'.(isset(self::OPTIONS[$key]) ? $key : 'estudos').'.webp';
    }

    public static function url(string $key): string
    {
        return asset(self::filename($key));
    }
}
