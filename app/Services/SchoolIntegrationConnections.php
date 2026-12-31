<?php

namespace App\Services;

use App\Exceptions\ChaitDeliveryException;
use App\Models\School;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class SchoolIntegrationConnections
{
    private const int MAX_WEBHOOK_RESPONSE_BYTES = 16_384;

    private const array UNAVAILABLE_FLOWS = ['flow_unavailable', 'connection_unavailable', 'conversation_unavailable', 'human', 'paused', 'blocked'];

    public function __construct(private SchoolIntegrationSettings $settings) {}

    public function testSmtp(School $school, string $recipient): void
    {
        $recipient = trim($recipient);
        Validator::make(['recipient' => $recipient], ['recipient' => ['required', 'email:rfc', 'max:255']], [], [
            'recipient' => 'e-mail de destino',
        ])->validate();

        $this->limitTests($school, 'smtp', 'smtp_connection');
        app(SchoolTransactionalEmail::class)->smtpTest($this, $school, $recipient);
        DB::transaction(function () use ($school): void {
            $current = School::lockForUpdate()->findOrFail($school->id);
            foreach ([...SchoolIntegrationSettings::SMTP_FIELDS, 'smtp_password'] as $field) {
                if ($current->getRawOriginal($field) !== $school->getRawOriginal($field)) {
                    return;
                }
            }
            $current->forceFill(['smtp_verified_at' => now()])->save();
        });
    }

    public function sendEmail(School $school, string $recipient, string $subject, #[\SensitiveParameter] string $body, #[\SensitiveParameter] ?string $html = null): void
    {
        try {
            $password = $school->smtp_password;
            $smtp = $this->settings->validateSmtp($school->only(SchoolIntegrationSettings::SMTP_FIELDS) + ['smtp_password' => $password], true);
            $host = $smtp['smtp_host'];
            $port = $smtp['smtp_port'];

            $address = $this->publicAddress($host, 'smtp_connection');

            $mailer = Mail::build([
                'transport' => 'smtp',
                'scheme' => $smtp['smtp_encryption'] === 'tls' ? 'smtps' : 'smtp',
                'host' => $host,
                'port' => $port,
                'username' => $smtp['smtp_username'],
                'password' => $password,
                'require_tls' => true,
                'timeout' => 5,
            ]);
            $stream = $mailer->getSymfonyTransport()->getStream();
            $stream->setHost($this->addressLiteral($address));
            if ($smtp['smtp_encryption'] === 'starttls') {
                $stream->disableTls();
            }
            $stream->setStreamOptions(['ssl' => [
                'peer_name' => $host,
                'verify_peer' => true,
                'verify_peer_name' => true,
                'crypto_method' => STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT,
            ]]);

            $sent = $mailer->send([], [], function (Message $message) use ($recipient, $smtp, $subject, $body, $html): void {
                $message->getSymfonyMessage()->text($body);
                if ($html !== null) {
                    $message->getSymfonyMessage()->html($html);
                }
                $message->to($recipient)
                    ->from($smtp['mail_from_address'], $smtp['mail_from_name'])
                    ->subject($subject);
            });
            if ($sent === null) {
                throw ValidationException::withMessages(['smtp_connection' => 'O envio do e-mail de teste foi interrompido.']);
            }
        } catch (TransportExceptionInterface|DecryptException) {
            Log::notice('Falha no teste de e-mail da escola', ['school_id' => $school->id]);

            throw ValidationException::withMessages(['smtp_connection' => 'O servidor SMTP não aceitou o e-mail de teste. Confira a conexão e as credenciais salvas.']);
        }
    }

    public function testChait(School $school, bool $credits = false): void
    {
        $this->limitTests($school, 'chait', 'chait_connection');
        $sample = $credits ? ChaitMessage::sample($school, 'school.credits_approved') : ChaitMessage::TEST_PAYLOAD;
        $this->sendChait($school, $sample, testing: true);
        $this->markChaitVerified($school);
    }

    public function testWhatsApp(School $school, #[\SensitiveParameter] string $recipient, string $event): void
    {
        $phone = app(CourseAccess::class)->whatsapp($recipient);
        $payload = ChaitMessage::sample($school, $event);
        unset($payload['email'], $payload['student_id'], $payload['lead_id']);
        $payload['event_id'] = (string) Str::ulid();
        $payload['whatsapp'] = $phone;

        $this->limitTests($school, 'chait', 'chait_connection');
        $response = $this->postChait($school, $payload, testing: true);

        if (! $response->ok()) {
            throw ValidationException::withMessages(['chait_connection' => "O Chait respondeu com HTTP {$response->status()}. Confira o webhook e o número de destino."]);
        }

        $this->markChaitVerified($school);
    }

    private function markChaitVerified(School $school): void
    {
        DB::transaction(function () use ($school): void {
            $current = School::lockForUpdate()->findOrFail($school->id);
            if ($current->getRawOriginal('chait_webhook_url') === $school->getRawOriginal('chait_webhook_url') && $current->chait_enabled === $school->chait_enabled) {
                $current->forceFill(['chait_verified_at' => now()])->save();
            }
        });
    }

    private function postChait(School $school, #[\SensitiveParameter] array $payload, bool $testing): Response
    {
        try {
            $url = $school->chait_webhook_url;
            $host = $this->settings->chaitHost($url);
            if (! extension_loaded('curl')) {
                throw ValidationException::withMessages(['chait_connection' => 'A extensão cURL é necessária para conectar ao Chait.']);
            }
            $address = $this->publicAddress($host, 'chait_connection');

            $payload['mensagem'] = ChaitMessage::forEvent($payload, $school->chait_messages ?? []);

            return Http::acceptJson()
                ->withoutRedirecting()
                ->connectTimeout(3)
                ->timeout(5)
                ->withOptions([
                    'proxy' => '',
                    'verify' => true,
                    'decode_content' => false,
                    'curl' => [
                        CURLOPT_RESOLVE => [$host.':443:'.$this->addressLiteral($address)],
                        CURLOPT_FRESH_CONNECT => true,
                        CURLOPT_FORBID_REUSE => true,
                    ],
                    'progress' => static fn (int $total, int $downloaded): bool => max($total, $downloaded) > self::MAX_WEBHOOK_RESPONSE_BYTES,
                ])
                ->post($url, $payload);
        } catch (DecryptException) {
            if (! $testing) {
                throw new ChaitDeliveryException('invalid_configuration');
            }

            throw ValidationException::withMessages(['chait_connection' => 'Salve novamente a URL do Chait.']);
        } catch (ConnectionException|GuzzleException) {
            Log::notice('Falha na conexão com Chait', ['school_id' => $school->id, 'testing' => $testing]);
            if (! $testing) {
                throw new ChaitDeliveryException('connection_failed', transient: true);
            }

            throw ValidationException::withMessages(['chait_connection' => 'Não foi possível conectar ao Chait. Confira a URL salva e tente novamente.']);
        }
    }

    /** @return array{status: string, reason: string, receipt_id?: string}|null */
    public function sendChait(School $school, #[\SensitiveParameter] array $payload, bool $testing = false): ?array
    {
        $response = $this->postChait($school, $payload, $testing);
        $body = strlen($response->body()) <= self::MAX_WEBHOOK_RESPONSE_BYTES ? $response->json() : null;
        if ($testing) {
            if (! $response->ok() || ! is_array($body) || ($body['status'] ?? null) !== 'received') {
                throw ValidationException::withMessages(['chait_connection' => 'O Chait não confirmou o evento de teste. Confira a URL e coloque o webhook em modo Teste.']);
            }

            return null;
        }
        if ($response->status() === 429 || in_array($response->status(), [500, 502, 503, 504], true)) {
            $retryAfter = $response->header('Retry-After');
            $delay = ctype_digit($retryAfter) ? min((int) $retryAfter, 2147483647)
                : max(0, (strtotime($retryAfter) ?: now()->timestamp) - now()->timestamp);

            throw new ChaitDeliveryException('http_'.$response->status(), transient: true, retryAfter: $delay);
        }
        if (in_array($payload['event'], ['school.registration_code', 'school.profile_code'], true) && $response->ok()) {
            return $this->codeConfirmation($response, $body);
        }
        if (! $response->ok() || ! is_array($body) || ! is_string($body['status'] ?? null)) {
            throw new ChaitDeliveryException('invalid_confirmation');
        }
        $flow = data_get($body, 'flow_result.status');
        $completed = $body['status'] === 'processed'
            || ($body['status'] === 'duplicate' && ($body['original_status'] ?? null) === 'processed');
        $result = ['status' => $completed && $flow === 'started' ? 'accepted' : 'attention'];
        $result['reason'] = match (true) {
            $completed && $flow === 'started' => 'flow_started',
            in_array($flow, self::UNAVAILABLE_FLOWS, true) => $flow,
            $body['status'] === 'ignored' => 'ignored',
            $completed => 'flow_not_confirmed',
            default => 'unexpected_confirmation',
        };
        if (is_string($body['receipt_id'] ?? null) && preg_match('/\A[a-zA-Z0-9_-]{1,128}\z/', $body['receipt_id'])) {
            $result['receipt_id'] = $body['receipt_id'];
        }

        return $result;
    }

    /** @return array{status: string, reason: string} */
    private function codeConfirmation(Response $response, mixed $body): array
    {
        if (! is_array($body)) {
            if (strlen($response->body()) > self::MAX_WEBHOOK_RESPONSE_BYTES
                || ! in_array(strtolower(trim($response->body())), ['', 'ok', 'true', 'success'], true)) {
                throw new ChaitDeliveryException('invalid_confirmation');
            }

            $body = [];
        }

        $status = $body['status'] ?? null;
        $flow = data_get($body, 'flow_result.status');
        $rejections = ['ignored', 'failed', 'error', 'rejected', ...self::UNAVAILABLE_FLOWS];
        if (($body['success'] ?? true) === false || ($body['ok'] ?? true) === false || ! empty($body['error'])
            || in_array($status, $rejections, true) || in_array($flow, $rejections, true)
            || ($status === 'duplicate' && ($body['original_status'] ?? null) !== 'processed')) {
            return ['status' => 'attention', 'reason' => 'webhook_rejected'];
        }

        return ['status' => 'accepted', 'reason' => 'webhook_received'];
    }

    private function limitTests(School $school, string $channel, string $field): void
    {
        if (RateLimiter::increment('school-integration-test:'.$school->id.':'.$channel) > 3) {
            throw ValidationException::withMessages([$field => 'Aguarde um minuto antes de testar novamente.']);
        }
    }

    private function publicAddress(string $host, string $field): string
    {
        $addresses = $this->resolveAddresses($host);
        if ($addresses === [] || array_filter($addresses, fn (string $address): bool => ! $this->isPublicAddress($address))) {
            throw ValidationException::withMessages([$field => 'O destino precisa resolver para um endereço público válido.']);
        }

        return $addresses[0];
    }

    /** @return list<string> */
    protected function resolveAddresses(string $host): array
    {
        $records = @dns_get_record($host, DNS_A | DNS_AAAA) ?: [];

        return [...array_column($records, 'ip'), ...array_column($records, 'ipv6')];
    }

    private function isPublicAddress(string $address): bool
    {
        if (! filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE)) {
            return false;
        }

        $firstByte = ord(inet_pton($address)[0]);

        return str_contains($address, ':') ? ($firstByte & 0xE0) === 0x20 : $firstByte < 224;
    }

    private function addressLiteral(string $address): string
    {
        return str_contains($address, ':') ? '['.$address.']' : $address;
    }
}
