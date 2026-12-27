<?php

namespace App\Services;

use App\Models\School;
use App\Models\SchoolStorageSetting;
use Aws\Exception\AwsException;
use GuzzleHttp\Exception\TransferException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;
use Throwable;

class SchoolStorageSettings
{
    public function __construct(private SchoolStorage $storage) {}

    public function test(School $school, #[SensitiveParameter] array $input, int $version): void
    {
        $this->verify($school, $input, $version, false, false);
    }

    public function save(School $school, #[SensitiveParameter] array $input, int $version, bool $confirmed): void
    {
        $this->verify($school, $input, $version, true, $confirmed);
    }

    private function verify(School $school, #[SensitiveParameter] array $input, int $version, bool $save, bool $confirmed): void
    {
        Gate::authorize('update', $school);
        $audit = [
            'school_id' => $school->id,
            'user_id' => auth()->id(),
            'operation' => $save ? 'save' : 'test',
        ];

        try {
            $current = $this->storage->settings($school->id);
            $this->assertVersion($current, $version);
            if ($save && $current && ! $confirmed) {
                throw ValidationException::withMessages(['confirmation' => 'Confirme que você está ciente do impacto da alteração.']);
            }

            $candidate = $this->candidate($school, $current, $input);
            $this->probe($candidate, $audit);
            if ($save) {
                $this->storage->serialized($school->id, function () use ($school, $candidate, $version): void {
                    $current = $this->storage->settings($school->id);
                    $this->assertVersion($current, $version);
                    if ($current && ($current->account_id !== $candidate->account_id || $current->bucket !== $candidate->bucket) && app(SchoolCapabilities::class)->isOfficial($school) && (DB::table('partner_media')->exists() || DB::table('partner_revisions')->exists())) {
                        throw ValidationException::withMessages(['bucket' => 'Preserve os arquivos compartilhados antes de alterar o destino.']);
                    }
                    $setting = $current ? clone $current : $school->storageSetting()->make();
                    $setting->fill($candidate->only(['account_id', 'bucket', 'public_url']));
                    $setting->access_key_id = $candidate->access_key_id;
                    $setting->secret_access_key = $candidate->secret_access_key;
                    $setting->verified_at = now();
                    $setting->version = $version + 1;
                    $setting->save();

                    if ($current && $current->account_id === $setting->account_id && $current->bucket === $setting->bucket) {
                        app(CoverVariants::class)->refreshStorageVersion($current, $setting);
                    }
                });
            }
        } catch (UniqueConstraintViolationException) {
            Log::warning('Operação de armazenamento R2', $audit + ['result' => 'bucket_in_use']);
            throw ValidationException::withMessages(['bucket' => 'Este bucket já está em uso em outra configuração.']);
        } catch (ValidationException|MediaUnavailable|DecryptException $exception) {
            if ($exception instanceof DecryptException) {
                Log::error('Falha na conexão com o armazenamento R2', $audit + [
                    'result' => 'failed',
                    'stage' => 'credentials',
                    'exception_class' => $exception::class,
                ]);
            } else {
                Log::warning('Operação de armazenamento R2', $audit + ['result' => 'failed']);
            }
            if ($exception instanceof ValidationException) {
                throw $exception;
            }

            throw ValidationException::withMessages(['storage' => 'Não foi possível validar leitura, escrita e remoção no bucket. Confira o nome, as chaves e as permissões.']);
        }

        Log::info('Operação de armazenamento R2', $audit + ['result' => 'success']);
    }

    private function assertVersion(?SchoolStorageSetting $current, int $version): void
    {
        if (($current?->version ?? 0) !== $version) {
            throw ValidationException::withMessages(['storage' => 'As configurações mudaram. Recarregue a página e tente novamente.']);
        }
    }

    private function candidate(School $school, ?SchoolStorageSetting $current, #[SensitiveParameter] array $input): SchoolStorageSetting
    {
        $fields = Validator::make($input, [
            'account_id' => ['required', 'string', 'regex:/\A[a-f0-9]{32}\z/i'],
            'bucket' => ['required', 'string', 'regex:/\A[a-z0-9][a-z0-9-]{1,61}[a-z0-9]\z/'],
            'public_url' => ['nullable', 'string', 'max:255', 'url:https', 'regex:~\Ahttps://[^/?#@]+/?\z~i'],
            'access_key_id' => ['nullable', 'string', 'max:128', 'regex:/\A[a-zA-Z0-9_-]+\z/'],
            'secret_access_key' => ['nullable', 'string', 'max:128', 'regex:/\A[a-zA-Z0-9_+\/=-]+\z/'],
        ], attributes: [
            'account_id' => 'Account ID',
            'bucket' => 'Bucket',
            'access_key_id' => 'Access Key ID',
            'secret_access_key' => 'Secret Access Key',
        ])->validate();

        $fields['account_id'] = strtolower($fields['account_id']);
        $fields['public_url'] = array_key_exists('public_url', $fields)
            ? (isset($fields['public_url']) ? rtrim($fields['public_url'], '/') : null)
            : $current?->public_url;
        if ($current && ($current->account_id !== $fields['account_id'] || $current->bucket !== $fields['bucket'])) {
            $fields['public_url'] = null;
        }
        if ($current?->account_id === $fields['account_id'] && $current->bucket === $fields['bucket']) {
            $fields['access_key_id'] = ($fields['access_key_id'] ?? null) ?: $current->access_key_id;
            $fields['secret_access_key'] = ($fields['secret_access_key'] ?? null) ?: $current->secret_access_key;
        }

        foreach (['access_key_id' => 'Access Key ID', 'secret_access_key' => 'Secret Access Key'] as $field => $label) {
            if (empty($fields[$field])) {
                throw ValidationException::withMessages([$field => 'Informe o campo '.$label.'.']);
            }
        }

        if (SchoolStorageSetting::where('account_id', $fields['account_id'])->where('bucket', $fields['bucket'])->where('school_id', '!=', $school->id)->exists()) {
            throw ValidationException::withMessages(['bucket' => 'Este bucket já está em uso em outra configuração.']);
        }

        return $school->storageSetting()->make($fields);
    }

    /** @param array{school_id: int, user_id: int|null, operation: string} $audit */
    private function probe(SchoolStorageSetting $candidate, array $audit): void
    {
        $context = $audit + ['account_id' => $candidate->account_id, 'bucket' => $candidate->bucket];
        $disk = $this->probeOperation(fn () => $this->storage->disk($candidate), $context + ['stage' => 'configure']);
        $path = 'schools/'.$candidate->school_id.'/.connection-test/'.Str::uuid();
        $payload = Str::random(32);

        try {
            $this->probeOperation(function () use ($disk, $path, $payload): void {
                if (! $disk->put($path, $payload, ['ContentType' => 'text/plain'])) {
                    throw new MediaUnavailable;
                }
            }, $context + ['stage' => 'write']);
            $this->probeOperation(function () use ($disk, $path, $payload): void {
                if ($disk->get($path) !== $payload) {
                    throw new MediaUnavailable;
                }
            }, $context + ['stage' => 'read']);
        } finally {
            $this->probeOperation(function () use ($disk, $path): void {
                if (! $disk->delete($path)) {
                    throw new MediaUnavailable;
                }
            }, $context + ['stage' => 'delete']);
        }
    }

    /** @param array{school_id: int, user_id: int|null, operation: string, account_id: string, bucket: string, stage: string} $context */
    private function probeOperation(callable $operation, array $context): mixed
    {
        try {
            return $operation();
        } catch (Throwable $exception) {
            $context += ['result' => 'failed', 'exception_class' => $exception::class];

            for ($cause = $exception; $cause !== null; $cause = $cause->getPrevious()) {
                $context['cause_class'] = $cause::class;

                if ($cause instanceof AwsException) {
                    $context += [
                        'aws_operation' => $cause->getCommand()->getName(),
                        'aws_error_code' => $cause->getAwsErrorCode(),
                        'http_status' => $cause->getStatusCode(),
                        'request_id' => $cause->getAwsRequestId(),
                        'connection_error' => $cause->isConnectionError(),
                    ];
                }

                if ($cause instanceof TransferException && preg_match('/\AcURL error (\d+):/', $cause->getMessage(), $matches) === 1) {
                    $context += ['curl_error_code' => (int) $matches[1]];
                }
            }

            Log::error('Falha na conexão com o armazenamento R2', $context);

            throw new MediaUnavailable;
        }
    }
}
