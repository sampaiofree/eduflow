<?php

namespace App\Services;

use GdImage;
use Illuminate\Validation\ValidationException;

class CourseImageEncoder
{
    public const int INTERMEDIATE_COVER_SIZE = 720;

    /** @return array<int, string> WebP bytes keyed by actual display width. */
    public function encode(string $bytes, bool $certificate, bool $intermediateCoverOnly = false): array
    {
        [$image] = $this->decode($bytes, 12_000_000);
        $sizes = $certificate ? [480 => 78, 1600 => 82] : [480 => 78, 960 => 82];
        if (! $certificate && max(imagesx($image), imagesy($image)) > self::INTERMEDIATE_COVER_SIZE) {
            $sizes = [480 => 78, self::INTERMEDIATE_COVER_SIZE => 80, 960 => 82];
        }
        if ($intermediateCoverOnly) {
            $sizes = array_intersect_key($sizes, [self::INTERMEDIATE_COVER_SIZE => true]);
        }

        $versions = [];
        foreach ($sizes as $limit => $quality) {
            $resized = $this->resize($image, $limit);
            $versions[imagesx($resized)] = $this->webp($resized, $quality);
        }

        return $versions;
    }

    /** @return array{image: string, thumbnail: string, reading: ?string, width: int, height: int} */
    public function encodePage(string $bytes): array
    {
        [$image, $type] = $this->decode($bytes, (int) config('eduflow.material_max_pixels'), (int) config('eduflow.material_max_dimension'));
        $limit = (int) config('eduflow.image_max_kb') * 1024;
        $encoded = $this->webp($image, $type === IMAGETYPE_JPEG ? 94 : IMG_WEBP_LOSSLESS);
        foreach ([94, 86] as $quality) {
            if (strlen($encoded) <= $limit) {
                break;
            }
            $encoded = $this->webp($image, $quality);
        }
        if (strlen($encoded) > $limit) {
            throw ValidationException::withMessages(['file' => 'A página otimizada ainda excede o tamanho permitido.']);
        }

        return [
            'image' => $encoded,
            'thumbnail' => $this->webp($this->resize($image, 320), 82),
            'reading' => $this->readingVariant($image, strlen($encoded)),
            'width' => imagesx($image),
            'height' => imagesy($image),
        ];
    }

    public function encodeReadingPage(string $bytes): ?string
    {
        [$image] = $this->decode($bytes, (int) config('eduflow.material_max_pixels'), (int) config('eduflow.material_max_dimension'));

        return $this->readingVariant($image, strlen($bytes));
    }

    private function readingVariant(GdImage $image, int $originalSize): ?string
    {
        $limit = 1920;
        if (max(imagesx($image), imagesy($image)) > $limit) {
            $image = $this->resize($image, $limit);
        }

        $bytes = $this->webp($image, 87);

        return strlen($bytes) < $originalSize ? $bytes : null;
    }

    /** @return array{GdImage, int} */
    private function decode(string $bytes, int $maxPixels, ?int $maxDimension = null): array
    {
        $invalid = fn (): ValidationException => ValidationException::withMessages(['file' => $maxDimension === null
            ? 'Não foi possível otimizar a imagem. Use uma imagem estática JPG, PNG ou WebP de até 12 megapixels.'
            : 'Use uma imagem estática JPG, PNG ou WebP de até '.($maxPixels / 1_000_000).' megapixels e '.$maxDimension.' px por lado.']);
        $info = @getimagesizefromstring($bytes);
        if (! $info || $maxPixels < $info[0] * $info[1] || ($maxDimension !== null && max($info[0], $info[1]) > $maxDimension) || ! function_exists('imagewebp')
            || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)
            || ($info[2] === IMAGETYPE_PNG && $this->animatedPng($bytes))
            || ($info[2] === IMAGETYPE_WEBP && substr($bytes, 12, 4) === 'VP8X' && isset($bytes[20]) && (ord($bytes[20]) & 2))) {
            throw $invalid();
        }
        $image = @imagecreatefromstring($bytes);
        if (! $image) {
            throw $invalid();
        }

        if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $stream = fopen('php://memory', 'w+b');
            try {
                fwrite($stream, $bytes);
                rewind($stream);
                $orientation = (int) (@exif_read_data($stream)['Orientation'] ?? 1);
            } finally {
                fclose($stream);
            }
            if (in_array($orientation, [2, 4, 5, 7], true)) {
                imageflip($image, IMG_FLIP_HORIZONTAL);
            }
            $angle = match ($orientation) {
                3, 4 => 180,
                6, 7 => -90,
                5, 8 => 90,
                default => 0,
            };
            if ($angle !== 0) {
                $rotated = imagerotate($image, $angle, 0);
                if (! $rotated) {
                    throw $invalid();
                }
                $image = $rotated;
            }
        }

        return [$image, $info[2]];
    }

    private function animatedPng(string $bytes): bool
    {
        for ($offset = 8, $size = strlen($bytes); $offset + 12 <= $size;) {
            $type = substr($bytes, $offset + 4, 4);
            if ($type === 'acTL') {
                return true;
            }
            $offset += 12 + unpack('N', $bytes, $offset)[1];
        }

        return false;
    }

    private function resize(GdImage $image, int $limit): GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1, $limit / max($width, $height));
        $w = max(1, (int) round($width * $scale));
        $h = max(1, (int) round($height * $scale));
        $output = imagecreatetruecolor($w, $h);
        imagealphablending($output, false);
        imagesavealpha($output, true);
        imagecopyresampled($output, $image, 0, 0, 0, 0, $w, $h, $width, $height);

        return $output;
    }

    private function webp(GdImage $image, int $quality): string
    {
        imagepalettetotruecolor($image);
        imagesavealpha($image, true);
        $stream = fopen('php://memory', 'w+b');
        try {
            if (@imagewebp($image, $stream, $quality)) {
                rewind($stream);
                $encoded = stream_get_contents($stream);
                if ($encoded && (@getimagesizefromstring($encoded)['mime'] ?? null) === 'image/webp') {
                    return $encoded;
                }
            }
        } finally {
            fclose($stream);
        }

        throw ValidationException::withMessages(['file' => 'Não foi possível converter a imagem para WebP.']);
    }
}
