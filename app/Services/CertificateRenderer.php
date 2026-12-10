<?php

namespace App\Services;

use App\Models\Certificate;
use App\Models\Course;
use App\Models\IssuedCertificate;
use App\Models\SchoolStorageSetting;
use chillerlan\QRCode\Output\QRGdImagePNG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use GdImage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

class CertificateRenderer
{
    public const array FIELDS = [
        'student_name' => 'Nome do aluno',
        'cpf' => 'CPF',
        'start_date' => 'Data de início',
        'completion_date' => 'Data de conclusão',
        'qr_code' => 'QR Code',
    ];

    private const array EXAMPLE = [
        'student_name' => 'Mariana Gonçalves de Araújo',
        'cpf' => 'CPF: 000.000.000-00',
        'start_date' => '01/12/2026',
        'completion_date' => '10/12/2026',
    ];

    private const string TEST_QR = 'EduFlow — prévia sem validade';

    public function __construct(private CertificateMedia $media, private CourseImageEncoder $images) {}

    public function validateMap(?array $map, bool $hasBack, bool $complete): void
    {
        $rules = ['layout_map' => 'nullable|array:'.implode(',', array_keys(self::FIELDS))];
        $presence = $complete ? 'required' : 'sometimes';
        foreach (self::FIELDS as $field => $label) {
            $key = 'layout_map.'.$field;
            $qr = $field === 'qr_code';
            $rules[$key] = [$presence, 'array:'.($qr ? 'page,x,y,size' : 'page,x,y,width,font_ratio,align,color')];
            $rules[$key.'.page'] = ['required_with:'.$key, $qr || ! $hasBack ? 'in:front' : 'in:front,back'];
            $rules[$key.'.x'] = ['required_with:'.$key, 'numeric', 'between:0,1'];
            $rules[$key.'.y'] = $rules[$key.'.x'];
            if ($qr) {
                $rules[$key.'.size'] = ['required_with:'.$key, 'numeric', 'gt:0', 'max:1'];
            } else {
                $rules[$key.'.width'] = ['required_with:'.$key, 'numeric', 'gt:0', 'max:1'];
                $rules[$key.'.font_ratio'] = ['required_with:'.$key, 'numeric', 'between:0.005,0.15'];
                $rules[$key.'.align'] = ['required_with:'.$key, 'in:left,center,right'];
                $rules[$key.'.color'] = ['required_with:'.$key, 'regex:/\A#[a-fA-F0-9]{6}\z/'];
            }
        }

        $validator = Validator::make(['layout_map' => $map], $rules);
        if ($validator->fails()) {
            throw $this->invalid('Confira as páginas, posições, tamanhos e os cinco campos do mapa. O QR Code deve ficar na frente.');
        }
    }

    public function validateConfiguration(Course $course, Certificate $certificate): void
    {
        if (! $certificate->template_front_path) {
            throw $this->invalid('Envie uma arte para a frente do certificado.');
        }

        $this->validateMap($certificate->layout_map, (bool) $certificate->template_back_path, true);
        foreach ($this->sides($certificate) as $side) {
            $this->render($course, $certificate, $side, self::EXAMPLE, preview: true);
        }
    }

    /** @return list<string> */
    public function sides(Certificate $certificate): array
    {
        return $certificate->template_back_path ? ['front', 'back'] : ['front'];
    }

    public function template(Course $course, Certificate $certificate, string $side): string
    {
        return $this->png($this->load($course, $certificate, $side));
    }

    public function preview(Course $course, Certificate $certificate, string $side): string
    {
        $this->validateMap($certificate->layout_map, (bool) $certificate->template_back_path, true);

        return $this->render($course, $certificate, $side, self::EXAMPLE, preview: true);
    }

    /** @param array<string, ?string> $text */
    public function render(Course $course, Certificate $certificate, string $side, #[SensitiveParameter] array $text, ?string $url = null, bool $preview = false, ?SchoolStorageSetting $settings = null): string
    {
        $image = $this->load($course, $certificate, $side, $settings);
        imagepalettetotruecolor($image);
        imagealphablending($image, true);
        if (! function_exists('imagettfbbox') || ! function_exists('imagettftext') || ! is_readable($this->font())) {
            throw $this->invalid('O renderizador de texto está indisponível.');
        }

        $width = imagesx($image);
        $height = imagesy($image);
        $regions = [];
        foreach ($certificate->layout_map as $field => $box) {
            if ($box['page'] !== $side) {
                continue;
            }
            $x = (int) round($box['x'] * $width);
            $y = (int) round($box['y'] * $height);

            if ($field === 'qr_code') {
                $boxWidth = (int) round($box['size'] * $width);
                $payload = $preview
                    ? str_pad(self::TEST_QR, strlen(IssuedCertificate::verificationLink($course->school_id, str_repeat('0', 64))))
                    : $url;
                $this->qr($image, $x, $y, $boxWidth, $payload);
                $boxHeight = $boxWidth;
            } else {
                $boxWidth = (int) round($box['width'] * $width);
                $value = $text[$field] ?? ($field === 'cpf' ? self::EXAMPLE['cpf'] : '');
                $boxHeight = $this->drawText($image, $x, $y, $boxWidth, $box['font_ratio'] * $width, $box['align'], $box['color'], $value, self::FIELDS[$field], $field !== 'cpf' || isset($text['cpf']));
            }

            foreach ($regions as [$otherX, $otherY, $otherWidth, $otherHeight]) {
                if ($x < $otherX + $otherWidth && $x + $boxWidth > $otherX && $y < $otherY + $otherHeight && $y + $boxHeight > $otherY) {
                    throw $this->invalid('Separe o campo '.self::FIELDS[$field].' dos demais campos da arte.');
                }
            }
            $regions[] = [$x, $y, $boxWidth, $boxHeight];
        }

        if ($preview) {
            $label = 'PRÉVIA — SEM VALIDADE';
            $size = max(12, round($width * 0.022));
            $bannerHeight = (int) ceil($size * 2.1);
            imagefilledrectangle($image, 0, 0, $width - 1, $bannerHeight, imagecolorallocate($image, 255, 255, 255));
            $this->drawText($image, 0, 4, $width, $size, 'center', '#9f1239', $label, $label);
        }

        return $this->png($image);
    }

    public function image(#[SensitiveParameter] string $bytes): GdImage
    {
        $info = @getimagesizefromstring($bytes);
        if (! in_array($info['mime'] ?? null, CertificateMedia::TEMPLATE_MIMES, true)) {
            throw $this->invalid('A arte base deve ser PNG ou JPEG.');
        }
        $memoryLimit = ini_parse_quantity(ini_get('memory_limit'));
        // Decoding and orientation can hold two four-byte raster buffers at once.
        if ($memoryLimit > 0 && memory_get_usage() + $info[0] * $info[1] * 8 + 8 * 1024 * 1024 > $memoryLimit) {
            throw $this->invalid('A arte excede a memória disponível para renderização. Use uma imagem menor ou peça à administração para revisar o limite de memória.');
        }

        return $this->images->decode($bytes, 12_000_000, 4096)[0];
    }

    private function load(Course $course, Certificate $certificate, string $side, ?SchoolStorageSetting $settings = null): GdImage
    {
        $path = $side === 'front' ? $certificate->template_front_path : $certificate->template_back_path;

        return $this->image($this->media->read($course, $path, 'templates', $settings));
    }

    private function drawText(GdImage $image, int $x, int $y, int $width, float $size, string $align, string $hex, #[SensitiveParameter] string $value, string $label, bool $draw = true): int
    {
        $size = (int) round($size);
        $minimum = max(10, (int) ceil(imagesx($image) * 0.005));
        if ($x + $width <= imagesx($image)) {
            for (; $size >= $minimum; $size--) {
                $bounds = imagettfbbox($size, 0, $this->font(), $value);
                if ($bounds === false) {
                    break;
                }
                $left = min($bounds[0], $bounds[2], $bounds[4], $bounds[6]);
                $top = min($bounds[1], $bounds[3], $bounds[5], $bounds[7]);
                $textWidth = max($bounds[0], $bounds[2], $bounds[4], $bounds[6]) - $left;
                $textHeight = max($bounds[1], $bounds[3], $bounds[5], $bounds[7]) - $top;
                if ($textWidth > $width || $y + $textHeight >= imagesy($image)) {
                    continue;
                }

                if ($draw) {
                    $offset = match ($align) {
                        'center' => intdiv($width - $textWidth, 2),
                        'right' => $width - $textWidth,
                        default => 0,
                    };
                    [$red, $green, $blue] = sscanf($hex, '#%02x%02x%02x');
                    if (imagettftext($image, $size, 0, $x + $offset - $left, $y - $top, imagecolorallocate($image, $red, $green, $blue), $this->font(), $value) === false) {
                        throw $this->invalid('Não foi possível desenhar o campo '.$label.'.');
                    }
                }

                return $textHeight;
            }
        }

        throw $this->invalid('O campo '.$label.' não cabe na arte com tamanho legível.');
    }

    private function qr(GdImage $image, int $x, int $y, int $size, string $value): void
    {
        if ($size < 1 || $x + $size > imagesx($image) || $y + $size > imagesy($image)) {
            throw $this->invalid('Posicione o QR Code inteiro dentro da frente.');
        }

        $options = new QROptions(['returnResource' => true, 'scale' => 1, 'imageTransparent' => false]);
        $code = new QRCode($options);
        $code->addByteSegment($value);
        $matrix = $code->getQRMatrix();
        $scale = intdiv($size, $matrix->getSize());
        if ($scale < 3) {
            throw $this->invalid('Aumente o QR Code para que possa ser lido na imagem.');
        }

        $options->scale = $scale;
        $qr = (new QRGdImagePNG($options, $matrix))->dump();
        $margin = intdiv($size - imagesx($qr), 2);
        imagefilledrectangle($image, $x, $y, $x + $size - 1, $y + $size - 1, imagecolorallocate($image, 255, 255, 255));
        imagecopy($image, $qr, $x + $margin, $y + $margin, 0, 0, imagesx($qr), imagesy($qr));
    }

    private function png(GdImage $image): string
    {
        imagepalettetotruecolor($image);
        imagealphablending($image, true);
        imagesavealpha($image, true);
        $stream = fopen('php://memory', 'w+b');
        try {
            if (! imagepng($image, $stream, 5)) {
                throw $this->invalid('Não foi possível gerar a imagem PNG.');
            }
            rewind($stream);
            $bytes = stream_get_contents($stream, CertificateMedia::MAX_PNG_BYTES + 1);
            if (! $bytes || strlen($bytes) > CertificateMedia::MAX_PNG_BYTES) {
                throw $this->invalid('O PNG excede 24 MiB. Use uma arte base mais leve.');
            }

            return $bytes;
        } finally {
            fclose($stream);
        }
    }

    private function font(): string
    {
        return resource_path('fonts/DejaVuSans.ttf');
    }

    private function invalid(string $message): ValidationException
    {
        return ValidationException::withMessages(['layout_map' => $message]);
    }
}
