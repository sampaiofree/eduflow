<?php

namespace App\Services;

class BrandColor
{
    public function foreground(string $hex): string
    {
        $rgb = array_map(function (string $part): float {
            $v = hexdec($part) / 255;

            return $v <= 0.04045 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        }, str_split(ltrim($hex, '#'), 2));
        $luminance = 0.2126 * $rgb[0] + 0.7152 * $rgb[1] + 0.0722 * $rgb[2];

        return (1.05 / ($luminance + 0.05)) >= (($luminance + 0.05) / 0.05) ? '#FFFFFF' : '#000000';
    }

    public function onSurface(string $hex): string
    {
        $rgb = array_map(hexdec(...), str_split(ltrim($hex, '#'), 2));
        for ($step = 0; $step < 40; $step++) {
            $linear = array_map(function (int $channel): float {
                $value = $channel / 255;

                return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
            }, $rgb);
            $luminance = 0.2126 * $linear[0] + 0.7152 * $linear[1] + 0.0722 * $linear[2];
            if (1.05 / ($luminance + 0.05) >= 4.5) {
                return sprintf('#%02X%02X%02X', ...$rgb);
            }
            $rgb = array_map(fn (int $channel): int => (int) floor($channel * 0.9), $rgb);
        }

        return '#000000';
    }
}
