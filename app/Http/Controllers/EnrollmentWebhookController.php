<?php

namespace App\Http\Controllers;

use App\Models\EnrollmentWebhook;
use App\Models\School;
use App\Services\EnrollmentWebhookPayload;
use App\Services\EnrollmentWebhookSettings;
use App\Services\EnrollmentWriter;
use App\Services\KavooEnrollment;
use App\Services\LicensingPaymentEvents;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class EnrollmentWebhookController extends Controller
{
    public function __invoke(Request $request, EnrollmentWriter $writer, EnrollmentWebhookSettings $settings): JsonResponse
    {
        $key = $request->route('key');
        if (! is_string($key) || ! preg_match('/\A[0-9a-f]{64}\z/', $key)) {
            return $this->respond(['message' => 'Credencial inválida.'], 401);
        }
        $hash = hash('sha256', $key);
        $webhook = null;
        try {
            $webhook = EnrollmentWebhook::where('key_hash', $hash)->whereHas('school', fn ($query) => $query->where('status', 'active'))->first();
            if (! $webhook) {
                return $this->respond(['message' => 'Credencial inválida.'], 401);
            }
            $limitKey = 'enrollment-webhook:school:'.$webhook->school_id;
            if (RateLimiter::increment($limitKey) > 60) {
                return $this->respond(['message' => 'Limite de chamadas atingido.'], 429, ['Retry-After' => RateLimiter::availableIn($limitKey)]);
            }
            if (app()->isProduction() && ! $request->isSecure()) {
                return $this->respond(['message' => 'HTTPS obrigatório.'], 422);
            }
            $json = $request->getContent();
            if (strlen($json) > EnrollmentWebhookPayload::MAX_BYTES) {
                return $this->respond(['message' => 'O JSON deve ter no máximo 128 KiB.'], 422);
            }

            return DB::transaction(function () use ($webhook, $hash, $json, $writer, $settings, $request): JsonResponse {
                $schoolQuery = School::whereKey($webhook->school_id)->where('status', 'active');
                if (DB::getDriverName() === 'sqlite') {
                    $schoolQuery->toBase()->update(['id' => DB::raw('id')]);
                }
                $school = $schoolQuery->lockForUpdate()->first();
                $current = EnrollmentWebhook::where('school_id', $webhook->school_id)->lockForUpdate()->find($webhook->id);
                abort_unless($school && $current && hash_equals($current->key_hash, $hash), 401, 'Credencial inválida.');
                if ($current->isTesting()) {
                    $settings->analyze($current, 'received', $json);
                    if ($current->provider === 'kavoo') {
                        app(KavooEnrollment::class)->sample($current, $json);
                    }
                    $payments = app(LicensingPaymentEvents::class);
                    $signature = $request->header('X-EduFlow-Signature');
                    if ($payments->handles($school, $json, $signature)) {
                        $settings->diagnose($current, $payments->testResult($current, $school, $json, $signature));

                        return $this->respond(['message' => 'Teste recebido. Nenhum crédito foi liberado.', 'test' => true], 200);
                    }
                    $settings->diagnose($current, 'Evento recebido — nenhuma matrícula criada');

                    return $this->respond(['message' => 'Evento recebido — nenhuma matrícula criada.', 'test' => true], 200);
                }
                abort_unless($current->enabled, 422, 'Integração desativada.');
                $financial = app(LicensingPaymentEvents::class);
                if ($current->provider !== 'kavoo' && $financial->handles($school, $json, $request->header('X-EduFlow-Signature'))) {
                    $result = $financial->receive($current, $school, $json, $request->header('X-EduFlow-Signature'));
                    $settings->diagnose($current, $result['status']);

                    return $this->respond($result, 202);
                }
                $result = $writer->createFromWebhook($current, $hash, $json, $request->header('X-EduFlow-Signature'));
                $settings->diagnose($current, match ($result['processing_status']) {
                    'partial' => 'Compra parcialmente processada — há ofertas pendentes',
                    'pending' => 'Compra pendente — nenhuma matrícula criada',
                    default => $result['created'] ? 'Matrículas criadas' : 'Já processada',
                });

                return $this->respond($result, match ($result['processing_status']) {
                    'partial' => 207,
                    'pending' => 422,
                    default => $result['created'] ? 201 : 200,
                });
            }, 3);
        } catch (ValidationException $exception) {
            $this->diagnoseFailure($webhook, isset($exception->errors()['external_offer_id']) || isset($exception->errors()['external_product_id']) ? 'Identificação comercial ausente ou inválida' : 'Dados inválidos');

            return $this->respond(['message' => $exception->validator->errors()->first(), 'errors' => $exception->errors()], 422);
        } catch (HttpExceptionInterface $exception) {
            $this->diagnoseFailure($webhook, match ($exception->getStatusCode()) {
                409 => 'Conflito de dados', 401 => 'Credencial inválida', default => 'Integração desativada ou indisponível',
            });

            return $this->respond(['message' => $exception->getMessage()], $exception->getStatusCode());
        } catch (Throwable) {
            Log::warning('Falha temporária no webhook de matrícula', ['webhook_id' => $webhook?->id]);
            $this->diagnoseFailure($webhook, 'Falha temporária');

            return $this->respond(['message' => 'Falha temporária. Tente novamente.'], 503, ['Retry-After' => 30]);
        }
    }

    private function diagnoseFailure(?EnrollmentWebhook $webhook, string $result): void
    {
        if ($webhook) {
            try {
                app(EnrollmentWebhookSettings::class)->diagnose($webhook, $result);
            } catch (Throwable) {
                // A cache outage must not expose the request through exception reporting.
            }
        }
    }

    private function respond(array $body, int $status, array $headers = []): JsonResponse
    {
        return response()->json($body, $status, ['Cache-Control' => 'no-store'] + $headers);
    }
}
