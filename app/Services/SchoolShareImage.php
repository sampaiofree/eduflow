<?php

namespace App\Services;

use App\Models\School;

class SchoolShareImage
{
    public function __construct(private BrandColor $colors) {}

    public function render(School $school): string
    {
        $photo = imagecreatefromwebp(public_path(SchoolBanners::filename($school->school_page['banner'] ?? 'estudos')));
        $image = imagecreatetruecolor(1200, 630);
        $primary = $school->primary_color;
        $foreground = $this->colors->foreground($primary) === '#FFFFFF' ? 0xFFFFFF : 0;
        imagefill($image, 0, 0, hexdec(ltrim($primary, '#')));
        $size = min(imagesx($photo), imagesy($photo));
        imagecopyresampled($image, $photo, 570, 0, (int) ((imagesx($photo) - $size) / 2), 0, 630, 630, $size, $size);

        $font = resource_path('fonts/DejaVuSans-Bold.ttf');
        imagettftext($image, 18, 0, 54, 100, $foreground, $font, 'CURSOS ONLINE');
        imagefilledrectangle($image, 54, 124, 134, 130, $foreground);

        $lines = [''];
        foreach (mb_str_split($school->name) as $character) {
            $index = array_key_last($lines);
            $next = $lines[$index].$character;
            if (imagettfbbox(35, 0, $font, $next)[2] > 464) {
                $break = mb_strrpos($lines[$index], ' ');
                if ($break !== false && $break > 4) {
                    $lines[$index] = mb_substr($next, 0, $break);
                    $lines[] = mb_substr($next, $break + 1);
                } else {
                    $lines[] = ltrim($character);
                }
            } else {
                $lines[$index] = $next;
            }
        }

        $count = min(count($lines), 5);
        foreach (array_slice($lines, 0, $count) as $index => $line) {
            if ($index === 4 && count($lines) > 5) {
                $line = mb_substr($line, 0, -2).'…';
            }
            imagettftext($image, 35, 0, 54, 357 - $count * 30 + $index * 60, $foreground, $font, $line);
        }
        imagettftext($image, 20, 0, 54, 552, $foreground, $font, 'Conheça a escola   →');

        ob_start();
        imagejpeg($image, null, 84);

        return (string) ob_get_clean();
    }
}
