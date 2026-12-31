<?php

namespace App\Services;

use App\Models\Course;
use App\Models\Plan;
use App\Models\School;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

class PixCheckout
{
    public function validatePlan(Plan $plan, string $field = 'pix_code'): void
    {
        if ($plan->exists && $plan->paymentOfferMappings()->exists()) {
            throw ValidationException::withMessages([$field => 'Este plano já está vinculado a uma oferta automática. Desvincule a oferta ou crie um plano separado para o Pix manual.']);
        }

        if ($plan->status === 'active' || filled($plan->pix_code)) {
            $this->validate($plan->pix_code, (int) $plan->price_cents, $plan->school, $field);
        }
    }

    /** @return array{recipient: string, hasAmount: bool} */
    public function validate(#[SensitiveParameter] ?string $code, int $priceCents, School $school, string $field = 'pix_code'): array
    {
        if (! preg_match('/\A[1-9][0-9]{9,14}\z/', (string) $school->supportWhatsapp())) {
            throw ValidationException::withMessages([$field => 'Confirme o WhatsApp de atendimento nos dados da escola para receber os comprovantes.']);
        }
        if (blank($code) || preg_match('~^https?://~i', $code)) {
            throw ValidationException::withMessages([$field => 'Cole o Pix Copia e Cola gerado pelo banco. Para usar um endereço da internet, selecione o link de checkout.']);
        }
        if (strlen($code) > 512 || ! str_starts_with($code, '000201') || preg_match('/[\x00-\x1F\x7F]/', $code)
            || ! preg_match('/6304[0-9A-Fa-f]{4}\z/', $code) || $this->checksum(substr($code, 0, -4)) !== strtoupper(substr($code, -4))) {
            throw $this->invalid($field);
        }

        $data = $this->fields($code, $field);
        $reference = $this->fields($data['62'] ?? '', $field);
        $recipient = trim($data['59'] ?? '');
        if (array_key_last($data) !== 63 || ($data['53'] ?? '') !== '986' || ($data['58'] ?? '') !== 'BR'
            || ! preg_match('/\A[0-9]{4}\z/', $data['52'] ?? '') || $recipient === '' || mb_strlen($recipient) > 25
            || blank($data['60'] ?? null) || mb_strlen($data['60']) > 15
            || ! preg_match('/\A(?:\*{3}|[A-Za-z0-9]{1,25})\z/', $reference['05'] ?? '')) {
            throw $this->invalid($field);
        }

        $account = null;
        foreach ($data as $id => $value) {
            if ($id < 26 || ($id > 51 && $id < 80)) {
                continue;
            }
            $template = $this->fields($value, $field);
            if (strtolower($template['00'] ?? '') !== 'br.gov.bcb.pix') {
                continue;
            }
            if ($account !== null || $id >= 80 || isset($template['25']) || isset($template['03'])) {
                throw $this->staticOnly($field);
            }
            $account = $template;
        }

        if (($data['01'] ?? '11') !== '11' || isset($data['55']) || isset($data['56']) || isset($data['57'])) {
            throw $this->staticOnly($field);
        }
        $key = $account['01'] ?? '';
        if (strlen($key) > 77 || (! filter_var($key, FILTER_VALIDATE_EMAIL)
            && ! preg_match('/\A(?:[0-9]{11}|[0-9]{14}|\+[1-9][0-9]{7,14}|[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12})\z/i', $key))) {
            throw $this->invalid($field);
        }

        if (isset($data['54'])) {
            if (! preg_match('/\A([0-9]{1,10})(?:\.([0-9]{1,2}))?\z/', $data['54'], $parts)) {
                throw $this->invalid($field);
            }
            $amount = ((int) $parts[1] * 100) + (int) str_pad($parts[2] ?? '', 2, '0');
            if ($priceCents < 1 || $amount !== $priceCents) {
                $pixAmount = Plan::formatPriceCents($amount);
                $planPrice = Plan::formatPriceCents($priceCents);

                throw ValidationException::withMessages([
                    $field => "O código Pix tem valor fixo de {$pixAmount}, mas o preço do plano é {$planPrice}. Confira o preço do plano. Se estiver correto, gere no banco um novo Pix de {$planPrice} ou sem valor definido.",
                ]);
            }
        }

        return ['recipient' => $recipient, 'hasAmount' => isset($data['54'])];
    }

    public function receiptUrl(Plan $plan, Course $course): string
    {
        $message = 'Olá! Quero enviar o comprovante do Pix de '.$plan->formattedPrice().' para o curso '.$course->title.' (plano '.$plan->name.').';

        return 'https://wa.me/'.$course->school->supportWhatsapp().'?text='.rawurlencode($message);
    }

    /** @return array{code: string, qr: string, whatsapp: string, amount: string, course: string, plan: string, school: string, recipient: string, hasAmount: bool} */
    public function forBuyer(Plan $plan): array
    {
        $school = $plan->school;
        $details = $this->validate($plan->pix_code, $plan->price_cents, $school);
        $options = new QROptions([
            'outputType' => QROutputInterface::GDIMAGE_PNG,
            'imageTransparent' => false,
            'scale' => 8,
        ]);
        $qr = new QRCode($options);
        $qr->addByteSegment($plan->pix_code);

        return $details + [
            'code' => $plan->pix_code,
            'qr' => $qr->render(),
            'whatsapp' => $this->receiptUrl($plan, $plan->course),
            'amount' => $plan->formattedPrice(),
            'course' => $plan->course->title,
            'plan' => $plan->name,
            'school' => $school->name,
        ];
    }

    /** @return array<int|string, string> */
    private function fields(#[SensitiveParameter] string $payload, string $field): array
    {
        $fields = [];
        $length = mb_strlen($payload);
        for ($offset = 0; $offset < $length;) {
            $header = mb_substr($payload, $offset, 4);
            if (strlen($header) !== 4 || ! ctype_digit($header)) {
                throw $this->invalid($field);
            }
            $id = substr($header, 0, 2);
            $size = (int) substr($header, 2);
            $offset += 4;
            if ($size === 0 || $offset + $size > $length || isset($fields[$id])) {
                throw $this->invalid($field);
            }
            $fields[$id] = mb_substr($payload, $offset, $size);
            $offset += $size;
        }

        return $fields;
    }

    /** BR Code, CRC-16/CCITT-FALSE, incluindo o cabeçalho 6304. */
    private function checksum(#[SensitiveParameter] string $payload): string
    {
        $crc = 0xFFFF;
        foreach (unpack('C*', $payload) as $byte) {
            $crc ^= $byte << 8;
            for ($bit = 0; $bit < 8; $bit++) {
                $crc = (($crc << 1) ^ (($crc & 0x8000) ? 0x1021 : 0)) & 0xFFFF;
            }
        }

        return sprintf('%04X', $crc);
    }

    private function invalid(string $field): ValidationException
    {
        return ValidationException::withMessages([$field => 'Código Pix inválido. Copie o Pix Copia e Cola completo no aplicativo do banco e cole novamente.']);
    }

    private function staticOnly(string $field): ValidationException
    {
        return ValidationException::withMessages([$field => 'Gere um Pix estático e reutilizável no banco. Cobranças dinâmicas ou de uso único não servem para vários alunos.']);
    }
}
