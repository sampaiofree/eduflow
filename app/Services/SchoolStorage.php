<?php

namespace App\Services;

use App\Models\Course;
use App\Models\School;
use App\Models\SchoolStorageSetting;
use Aws\CommandInterface;
use Aws\Exception\AwsException;
use Aws\S3\Exception\S3Exception;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Filesystem\LocalFilesystemAdapter;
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

    public function brand(int $schoolId): ?SchoolStorageSetting
    {
        if (School::whereKey($schoolId)->whereNotNull('partner_since')->exists()) {
            $official = app(SchoolCapabilities::class)->officialSchoolId();

            return $official ? $this->settings($official) : null;
        }

        return $this->settings($schoolId);
    }

    public function requireBrand(int $schoolId): SchoolStorageSetting
    {
        return $this->brand($schoolId) ?? throw ValidationException::withMessages(['storage' => self::SETUP_REQUIRED]);
    }

    public function track(SchoolStorageSetting $settings, string $path, int $bytes, string $purpose = 'brand', bool $deferQuota = false): void
    {
        if (! preg_match('~^schools/(\d+)/~', $path, $match) || (int) $match[1] === $settings->school_id) {
            return;
        }
        $school = (int) $match[1];
        if ($purpose === 'brand' && ! $deferQuota) {
            $limit = (int) app(PartnerPlatform::class)->options()['quota'] * 1024 * 1024;
            if (DB::table('partner_media')->where('school_id', $school)->where('purpose', 'brand')->sum('bytes') + $bytes > $limit) {
                throw ValidationException::withMessages(['file' => 'Limite de personalização atingido. Escolha uma imagem menor.']);
            }
        }
        DB::table('partner_media')->insert(['school_id' => $school, 'path' => $path, 'bytes' => $bytes, 'storage_version' => $settings->version, 'purpose' => $purpose, 'created_at' => now()]);
    }

    public function reconcileBrand(Course|School $owner, bool $uploaded): void
    {
        $school = $owner instanceof School ? $owner->id : $owner->school_id;
        $media = DB::table('partner_media')->where('school_id', $school)->whereIn('purpose', ['retained', 'brand']);
        if ($owner instanceof School) {
            $references = $owner->fresh()->only(['logo_path', 'certificate_template_front_path', 'certificate_template_back_path']);
            $media->where(function ($q) use ($school): void {
                $q->where('path', 'like', "schools/$school/brand/%")->orWhere('path', 'like', "schools/$school/certificate-issuance/templates/%");
            });
        } else {
            $references = [$owner->fresh()->only(['cover_path', 'cover_variants', 'presentation_testimonials'])];
            $media->where('path', 'like', "schools/$school/courses/$owner->id/%");
        }
        $paths = collect($references)->flatten()->filter(fn ($path) => is_string($path) && str_starts_with($path, "schools/$school/"))->unique();
        (clone $media)->whereNotIn('path', $paths)->where('purpose', 'brand')->update(['purpose' => 'retained']);
        (clone $media)->whereIn('path', $paths)->where('purpose', 'retained')->update(['purpose' => 'brand']);
        if ($uploaded && DB::table('partner_media')->where('school_id', $school)->where('purpose', 'brand')->sum('bytes') > (int) app(PartnerPlatform::class)->options()['quota'] * 1024 * 1024) {
            throw ValidationException::withMessages(['file' => 'Limite de personalização atingido. Escolha uma imagem menor.']);
        }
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

    public function diskForPath(SchoolStorageSetting $settings, string $path): FilesystemAdapter
    {
        if (app()->isLocal() && $this->authorizedPath($path, '')) {
            $root = Storage::disk('local')->path("catalog/{$settings->school_id}/{$settings->version}");
            if (is_file($root.'/'.$path)) {
                return Storage::build(['driver' => 'local', 'root' => $root, 'throw' => true]);
            }
        }

        return $this->disk($settings);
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
                $disk = $this->diskForPath($settings, $path);
                if ($disk instanceof LocalFilesystemAdapter) {
                    return ['mime' => $disk->mimeType($path), 'size' => $disk->size($path)];
                }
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

    public function deleteUncommitted(int $schoolId, int $version, array $paths): void
    {
        $this->serialized($schoolId, function () use ($schoolId, $version, $paths): void {
            $settings = $this->settings($schoolId);
            if ($settings?->version !== $version) {
                return;
            }

            foreach ($paths as $path) {
                try {
                    $this->perform(fn () => $this->diskForPath($settings, $path)->delete($path));
                } catch (MediaUnavailable) {
                    Log::warning('Falha ao limpar objeto de mídia', ['school_id' => $schoolId]);
                }
            }
        });
    }
}
