<?php

namespace App\Services;

use App\Models\Certificate;
use App\Models\Course;
use App\Models\IssuedCertificate;
use App\Models\School;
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
        'course_title' => 'Nome comercial do curso',
        'course_certificate_title' => 'Nome padrão para certificados',
        'certificate_title' => 'Nome da certificação',
        'hours' => 'Carga horária',
        'issue_date' => 'Data de emissão',
        'curriculum' => 'Conteúdo programático',
    ];

    public const array EXAMPLE = [
        'student_name' => 'Mariana Gonçalves de Araújo e Albuquerque',
        'course_title' => 'Combo Profissional — Administrativo e Informática',
        'course_certificate_title' => 'Auxiliar Administrativo e Informática',
        'certificate_title' => 'Formação Profissional',
        'hours' => '120',
        'issue_date' => '11/12/2026',
        'curriculum' => "Introdução à administração\nOrganização de documentos\nAtendimento ao público\nInformática aplicada",
        'cpf' => 'CPF: 000.000.000-00',
        'start_date' => '01/12/2026',
        'completion_date' => '10/12/2026',
    ];

    private const string TEST_QR = 'EduFlow — prévia sem validade';

    public function __construct(private CertificateMedia $media, private CourseImageEncoder $images) {}

    public function validateMap(?array $map, bool $hasBack, bool $complete, bool $schoolDefault = false): void
    {
        $rules = ['layout_map' => 'nullable|array:'.implode(',', array_keys(self::FIELDS))];
        $required = $schoolDefault ? ['student_name', 'qr_code', 'hours'] : ['student_name', 'qr_code'];
        foreach (self::FIELDS as $field => $label) {
            $key = 'layout_map.'.$field;
            $qr = $field === 'qr_code';
            $rules[$key] = [$complete && in_array($field, $required, true) ? 'required' : 'sometimes', 'array:'.($qr ? 'page,x,y,size' : 'page,x,y,width,font_ratio,align,color,bold,auto_fit,height,line_spacing')];
            $rules[$key.'.page'] = ['required_with:'.$key, $field === 'curriculum' ? ($hasBack ? 'in:back' : 'in:unavailable') : ($qr || ! $hasBack ? 'in:front' : 'in:front,back')];
            $rules[$key.'.x'] = ['required_with:'.$key, 'numeric', 'between:0,1'];
            $rules[$key.'.y'] = $rules[$key.'.x'];
            if ($qr) {
                $rules[$key.'.size'] = ['required_with:'.$key, 'numeric', 'gt:0', 'max:1'];
            } else {
                $rules[$key.'.width'] = ['required_with:'.$key, 'numeric', 'gt:0', 'max:1'];
                $rules[$key.'.font_ratio'] = ['required_with:'.$key, 'numeric', 'between:0.005,0.15'];
                $rules[$key.'.bold'] = ['sometimes', 'boolean'];
                $rules[$key.'.auto_fit'] = ['sometimes', 'boolean'];
                $rules[$key.'.height'] = [$field === 'curriculum' ? 'required_with:'.$key : 'sometimes', 'numeric', 'gt:0', 'max:1'];
                $rules[$key.'.line_spacing'] = ['sometimes', 'numeric', 'between:1,2'];
                $rules[$key.'.align'] = ['required_with:'.$key, 'in:left,center,right'];
                $rules[$key.'.color'] = ['required_with:'.$key, 'regex:/\A#[a-fA-F0-9]{6}\z/'];
            }
        }

        if ($complete && $schoolDefault && ! array_intersect(['course_title', 'course_certificate_title', 'certificate_title'], array_keys($map ?? []))) {
            throw $this->invalid('Mapeie pelo menos um nome do curso ou da certificação no modelo padrão.');
        }
        $validator = Validator::make(['layout_map' => $map], $rules);
        if ($validator->fails()) {
            throw $this->invalid('Confira os campos obrigatórios, páginas, posições e tamanhos. O QR deve ficar na frente e o conteúdo programático no verso.');
        }
    }

    public function validateConfiguration(Course|School $course, Certificate|CertificateTemplate $certificate): void
    {
        $template = $this->configuration($certificate);
        app(CertificateTemplateResolver::class)->validate($template);
        foreach ($this->sides($template) as $side) {
            $this->render($course, $template, $side, self::EXAMPLE, preview: true);
        }
    }

    /** @return list<string> */
    public function sides(Certificate|CertificateTemplate $certificate): array
    {
        return $this->configuration($certificate)->template_back_path ? ['front', 'back'] : ['front'];
    }

    public function template(Course|School $course, Certificate|CertificateTemplate $certificate, string $side): string
    {
        return $this->png($this->load($this->configuration($certificate), $side));
    }

    public function preview(Course|School $course, Certificate|CertificateTemplate $certificate, string $side): string
    {
        $template = $this->configuration($certificate);
        app(CertificateTemplateResolver::class)->validate($template);

        return $this->render($course, $template, $side, self::EXAMPLE, preview: true);
    }

    private function configuration(Certificate|CertificateTemplate $certificate): CertificateTemplate
    {
        return $certificate instanceof CertificateTemplate ? $certificate : app(CertificateTemplateResolver::class)->resolve($certificate);
    }

    /** @param array<string, ?string> $text */
    public function render(Course|School $course, Certificate|CertificateTemplate $certificate, string $side, #[SensitiveParameter] array $text, ?string $url = null, bool $preview = false, ?SchoolStorageSetting $settings = null): string
    {
        $certificate = $this->configuration($certificate);
        $image = $this->load($certificate, $side, $settings);
        imagepalettetotruecolor($image);
        imagealphablending($image, true);
        if (! function_exists('imagettfbbox') || ! function_exists('imagettftext') || ! is_readable($this->font())) {
            throw $this->invalid('O renderizador de texto está indisponível.');
        }

        $width = imagesx($image);
        $height = imagesy($image);
        $regions = [];
        foreach ($certificate->layout_map as $field => $box) {
            $extent = $box['size'] ?? $box['width'];
            if ($box['x'] + $extent > 1.000001 || (isset($box['height']) && $box['y'] + $box['height'] > 1.000001)) {
                throw $this->invalid('Posicione o campo '.self::FIELDS[$field].' inteiro dentro da arte.');
            }
            if ($box['page'] !== $side) {
                continue;
            }
            $x = (int) round($box['x'] * $width);
            $y = (int) round($box['y'] * $height);

            if ($field === 'qr_code') {
                $boxWidth = (int) round($box['size'] * $width);
                $payload = $preview
                    ? str_pad(self::TEST_QR, strlen(IssuedCertificate::verificationLink($course instanceof School ? $course->id : $course->school_id, str_repeat('0', 64))))
                    : $url;
                $this->qr($image, $x, $y, $boxWidth, $payload);
                $boxHeight = $boxWidth;
            } else {
                $boxWidth = (int) round($box['width'] * $width);
                $value = $text[$field] ?? '';
                if ($field === 'curriculum' && blank($value)) {
                    throw $this->invalid('Conteúdo programático vazio. Vincule videoaulas ao plano ou informe o texto no modelo personalizado.');
                }
                $boxHeight = $this->drawText($image, $x, $y, $boxWidth, $box['font_ratio'] * $width, $box['align'], $box['color'], $value, self::FIELDS[$field], $field !== 'cpf' || isset($text['cpf']), $box);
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
            $previewImage = imagecreatetruecolor($width, $height + $bannerHeight);
            imagefill($previewImage, 0, 0, imagecolorallocate($previewImage, 255, 255, 255));
            imagecopy($previewImage, $image, 0, $bannerHeight, 0, 0, $width, $height);
            $image = $previewImage;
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

    private function load(CertificateTemplate $certificate, string $side, ?SchoolStorageSetting $settings = null): GdImage
    {
        $path = $side === 'front' ? $certificate->template_front_path : $certificate->template_back_path;

        return $this->image($this->media->read($certificate->owner, $path, 'templates', $settings));
    }

    private function drawText(GdImage $image, int $x, int $y, int $width, float $size, string $align, string $hex, #[SensitiveParameter] string $value, string $label, bool $draw = true, array $box = []): int
    {
        $size = (int) round($size);
        $font = $this->font((bool) ($box['bold'] ?? false));
        if (isset($box['height'])) {
            return $this->drawMultiline($image, $x, $y, $width, (int) round($box['height'] * imagesy($image)), $size, $align, $hex, $value, $label, $box, $draw);
        }
        $minimum = max(10, (int) ceil(imagesx($image) * 0.005));
        if ($x + $width <= imagesx($image)) {
            for ($initialSize = $size; $size >= $minimum; $size--) {
                if (! ($box['auto_fit'] ?? true) && $size !== $initialSize) {
                    break;
                }
                $bounds = imagettfbbox($size, 0, $font, $value);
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
                    if (imagettftext($image, $size, 0, $x + $offset - $left, $y - $top, imagecolorallocate($image, $red, $green, $blue), $font, $value) === false) {
                        throw $this->invalid('Não foi possível desenhar o campo '.$label.'.');
                    }
                }

                return $textHeight;
            }
        }

        throw $this->invalid('O campo '.$label.' não cabe na arte com tamanho legível.');
    }

    /** @param array<string, mixed> $box */
    private function drawMultiline(GdImage $image, int $x, int $y, int $width, int $height, int $size, string $align, string $hex, #[SensitiveParameter] string $value, string $label, array $box, bool $draw): int
    {
        if ($width < 1 || $height < 1 || $x + $width > imagesx($image) || $y + $height > imagesy($image)) {
            throw $this->invalid('Posicione a área de '.$label.' inteira dentro da arte.');
        }
        $font = $this->font((bool) ($box['bold'] ?? false));
        $minimum = max(10, (int) ceil(imagesx($image) * 0.005));
        for ($initialSize = $size; $size >= $minimum; $size--) {
            if (! ($box['auto_fit'] ?? true) && $size !== $initialSize) {
                break;
            }
            $lines = $this->wrap($value, $width, $size, $font);
            if ($lines === null) {
                continue;
            }
            $bounds = imagettfbbox($size, 0, $font, 'Ágj');
            $top = min($bounds[1], $bounds[3], $bounds[5], $bounds[7]);
            $lineHeight = max($bounds[1], $bounds[3], $bounds[5], $bounds[7]) - $top;
            $step = (int) ceil($lineHeight * ($box['line_spacing'] ?? 1.2));
            if ($lineHeight + (count($lines) - 1) * $step > $height) {
                continue;
            }
            if ($draw) {
                [$red, $green, $blue] = sscanf($hex, '#%02x%02x%02x');
                $color = imagecolorallocate($image, $red, $green, $blue);
                foreach ($lines as $index => $line) {
                    $bounds = imagettfbbox($size, 0, $font, $line);
                    $left = min($bounds[0], $bounds[2], $bounds[4], $bounds[6]);
                    $textWidth = max($bounds[0], $bounds[2], $bounds[4], $bounds[6]) - $left;
                    $offset = match ($align) {
                        'center' => intdiv($width - $textWidth, 2),
                        'right' => $width - $textWidth,
                        default => 0,
                    };
                    if (imagettftext($image, $size, 0, $x + $offset - $left, $y - $top + $index * $step, $color, $font, $line) === false) {
                        throw $this->invalid('Não foi possível desenhar o campo '.$label.'.');
                    }
                }
            }

            return $height;
        }

        throw $this->invalid('O campo '.$label.' não cabe com tamanho legível. Amplie a área ou reduza o conteúdo no modelo personalizado.');
    }

    /** @return list<string>|null */
    private function wrap(#[SensitiveParameter] string $text, int $width, int $size, string $font): ?array
    {
        $measure = function (string $value) use ($size, $font): int {
            $bounds = imagettfbbox($size, 0, $font, $value);

            return max($bounds[0], $bounds[2], $bounds[4], $bounds[6]) - min($bounds[0], $bounds[2], $bounds[4], $bounds[6]);
        };
        $lines = [];
        foreach (preg_split('/\R/u', $text) as $paragraph) {
            $line = '';
            foreach (preg_split('/\s+/u', trim($paragraph), -1, PREG_SPLIT_NO_EMPTY) as $word) {
                $candidate = $line === '' ? $word : $line.' '.$word;
                if ($measure($candidate) <= $width) {
                    $line = $candidate;

                    continue;
                }
                if ($line !== '') {
                    $lines[] = $line;
                    $line = '';
                }
                foreach (mb_str_split($word) as $character) {
                    if ($measure($line.$character) > $width) {
                        if ($line === '') {
                            return null;
                        }
                        $lines[] = $line;
                        $line = '';
                    }
                    $line .= $character;
                }
            }
            $lines[] = $line;
        }

        return $lines;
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

    private function font(bool $bold = false): string
    {
        return resource_path($bold ? 'fonts/DejaVuSans-Bold.ttf' : 'fonts/DejaVuSans.ttf');
    }

    private function invalid(string $message): ValidationException
    {
        return ValidationException::withMessages(['layout_map' => $message]);
    }
}
