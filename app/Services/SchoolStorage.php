<?php

namespace App\Services;

use App\Models\School;
use App\Models\SchoolStorageSetting;
use Aws\CommandInterface;
use Aws\Exception\AwsException;
use Aws\S3\Exception\S3Exception;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use League\Flysystem\FilesystemException;

class SchoolStorage
{
    public const string PUBLIC_CACHE_CONTROL = 'public, max-age=2592000, immutable';

    public const string SETUP_REQUIRED = 'Configure e valide o Cloudflare R2 em Configurações da escola → Armazenamento.';

    public function settings(int $schoolId): ?SchoolStorageSetting
    {
        return SchoolStorageSetting::where('school_id', $schoolId)->whereNotNull('verified_at')->first();
    }

    public function requireSettings(int $schoolId): SchoolStorageSetting
    {
        return $this->settings($schoolId) ?? throw ValidationException::withMessages(['storage' => self::SETUP_REQUIRED]);
    }

    public function disk(SchoolStorageSetting $settings): FilesystemAdapter
    {
        try {
            $key = $settings->access_key_id;
            $secret = $settings->secret_access_key;
        } catch (DecryptException) {
            throw new MediaUnavailable;
        }

        $disk = Storage::build([
            'driver' => 's3',
            'key' => $key,
            'secret' => $secret,
            'region' => 'auto',
            'bucket' => $settings->bucket,
            'endpoint' => 'https://'.$settings->account_id.'.r2.cloudflarestorage.com',
            'use_path_style_endpoint' => true,
            'visibility' => 'private',
            'stream_reads' => true,
            'throw' => true,
            'report' => false,
            'request_checksum_calculation' => 'when_required',
            'response_checksum_validation' => 'when_required',
            'retries' => 0,
            'http' => ['connect_timeout' => 3, 'timeout' => 15, 'allow_redirects' => false],
        ]);

        $disk->getClient()->getHandlerList()->appendInit(
            static fn (callable $next): callable => static function (CommandInterface $command, $request = null) use ($next) {
                unset($command['ACL']);

                return $next($command, $request);
            },
        );

        return $disk;
    }

    public function authorizedPath(?string $path, string $prefix): bool
    {
        return $path !== null && str_starts_with($path, $prefix)
            && preg_match('~^[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+)*/[a-zA-Z0-9_.-]+\z~', $path) === 1
            && ! str_contains($path, '..');
    }

    public function publicObjectUrl(string $origin, ?string $path, string $prefix): ?string
    {
        return $this->authorizedPath($path, $prefix) ? $origin.'/'.$path : null;
    }

    /** @return array{mime: string, size: int}|null */
    public function metadata(SchoolStorageSetting $settings, string $path): ?array
    {
        return $this->perform(function () use ($settings, $path): ?array {
            try {
                $object = $this->disk($settings)->getClient()->headObject(['Bucket' => $settings->bucket, 'Key' => $path]);
            } catch (S3Exception $exception) {
                if ($exception->getStatusCode() === 404) {
                    return null;
                }

                throw $exception;
            }

            return ['mime' => (string) $object['ContentType'], 'size' => (int) $object['ContentLength']];
        });
    }

    public function serialized(int $schoolId, callable $operation): mixed
    {
        return DB::transaction(function () use ($schoolId, $operation): mixed {
            School::lockForUpdate()->findOrFail($schoolId);

            return $operation();
        });
    }

    public function perform(callable $operation): mixed
    {
        try {
            return $operation();
        } catch (FilesystemException|AwsException) {
            throw new MediaUnavailable;
        }
    }

    public function deleteUncommitted(int $schoolId, int $version, array $paths): void
    {
        $this->serialized($schoolId, function () use ($schoolId, $version, $paths): void {
            $settings = $this->settings($schoolId);
            if ($settings?->version !== $version) {
                return;
            }

            $disk = $this->disk($settings);
            foreach ($paths as $path) {
                try {
                    $this->perform(fn () => $disk->delete($path));
                } catch (MediaUnavailable) {
                    Log::warning('Falha ao limpar objeto de mídia', ['school_id' => $schoolId]);
                }
            }
        });
    }
}
