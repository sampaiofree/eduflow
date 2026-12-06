<?php

namespace App\Services;

use App\Jobs\DeleteMediaObjects;
use App\Models\School;
use App\Models\SchoolStorageSetting;
use Aws\CommandInterface;
use Aws\Exception\AwsException;
use Aws\S3\Exception\S3Exception;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use League\Flysystem\FilesystemException;
use Throwable;

class SchoolStorage
{
    public const string SETUP_REQUIRED = 'Configure e valide o Cloudflare R2 em Escolas → Armazenamento.';

    public const string CACHE_CONTROL = 'public, max-age=31536000, immutable, no-transform';

    public function settings(int $schoolId): ?SchoolStorageSetting
    {
        return SchoolStorageSetting::where('school_id', $schoolId)->whereNotNull('verified_at')->first();
    }

    public function requireSettings(int $schoolId): SchoolStorageSetting
    {
        return $this->settings($schoolId) ?? throw ValidationException::withMessages(['storage' => self::SETUP_REQUIRED]);
    }

    public function version(SchoolStorageSetting $settings): string
    {
        return hash('sha256', 'school-r2|'.$settings->school_id.'|'.$settings->id.'|'.$settings->version);
    }

    public function url(?string $path, string $prefix): ?string
    {
        $base = $this->baseUrl();

        return $base !== null && $this->authorizedPath($path, $prefix) ? $base.'/'.$path : null;
    }

    public function baseUrl(): ?string
    {
        $url = config('eduflow.media_url');

        if (! is_string($url) || ! preg_match('~\Ahttps://[a-z0-9.-]+/?\z~i', $url)) {
            return null;
        }

        return rtrim($url, '/');
    }

    public function migrationDisk(): FilesystemAdapter
    {
        foreach (['endpoint', 'bucket', 'key', 'secret'] as $field) {
            if (blank(config('filesystems.disks.r2_media.'.$field))) {
                throw ValidationException::withMessages(['storage' => 'Configure o bucket de destino antes de executar a migração de mídia.']);
            }
        }

        return $this->withoutAcl(Storage::disk('r2_media'));
    }

    public function disk(SchoolStorageSetting $settings): FilesystemAdapter
    {
        try {
            return $this->withoutAcl(Storage::build(array_replace(config('filesystems.disks.r2_media'), [
                'endpoint' => 'https://'.$settings->account_id.'.r2.cloudflarestorage.com',
                'bucket' => $settings->bucket,
                'key' => $settings->access_key_id,
                'secret' => $settings->secret_access_key,
            ])));
        } catch (DecryptException) {
            throw new MediaUnavailable;
        }
    }

    private function withoutAcl(FilesystemAdapter $disk): FilesystemAdapter
    {
        if ($disk instanceof AwsS3V3Adapter) {
            $handlers = $disk->getClient()->getHandlerList();
            $handlers->remove('eduflow-r2-acl');
            $handlers->appendInit(
                static fn (callable $next): callable => static function (CommandInterface $command, $request = null) use ($next) {
                    unset($command['ACL']);

                    return $next($command, $request);
                },
                'eduflow-r2-acl',
            );
        }

        return $disk;
    }

    public function authorizedPath(?string $path, string $prefix): bool
    {
        return $path !== null && str_starts_with($path, $prefix)
            && preg_match('~^[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+)*/[a-zA-Z0-9_.-]+\z~', $path) === 1
            && ! str_contains($path, '..');
    }

    /** @return array{mime: string, size: int}|null */
    public function metadata(SchoolStorageSetting $settings, string $path): ?array
    {
        return $this->perform(function () use ($settings, $path): ?array {
            $disk = $this->disk($settings);
            if (! $disk instanceof AwsS3V3Adapter) {
                return $disk->fileExists($path) ? ['mime' => $disk->mimeType($path), 'size' => $disk->size($path)] : null;
            }

            try {
                $object = $disk->getClient()->headObject(['Bucket' => $settings->bucket, 'Key' => $path]);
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

    /** @param list<string> $paths */
    public function deleteUncommitted(SchoolStorageSetting $settings, array $paths): void
    {
        foreach (array_chunk($paths, 100) as $batch) {
            $job = new DeleteMediaObjects($settings->school_id, $this->version($settings), $batch);
            try {
                $job->handle($this, app(MediaReferences::class));
            } catch (Throwable) {
                dispatch($job);
            }
        }
    }
}
