<?php

namespace App\Services;

use App\Models\Course;
use App\Models\SchoolStorageSetting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

class LicensedMaterialMedia
{
    private const int MAX_BYTES = 16 * 1024 * 1024;

    public function __construct(private SchoolStorage $storage, private CourseFiles $files) {}

    public function protectedPath(?string $path): bool
    {
        return is_string($path) && str_ends_with($path, '.enc');
    }

    public function copy(Course $source, Course $target, SchoolStorageSetting $from, SchoolStorageSetting $to, string $path, int $import): string
    {
        $bytes = $this->read($source, $path, $from, false);
        $destination = $this->destination($target, $path, $import);
        $disk = $this->storage->disk($to);
        $payload = Crypt::encryptString($bytes);
        if (! $this->storage->perform(fn () => $disk->put($destination, $payload, ['ContentType' => 'application/octet-stream', 'CacheControl' => 'private, no-store', 'visibility' => 'private']))) {
            throw new MediaUnavailable;
        }
        $digest = hash('sha256', $bytes);
        unset($bytes, $payload);
        if (! hash_equals($digest, hash('sha256', $this->read($target, $destination, $to)))) {
            throw new MediaUnavailable;
        }

        return $destination;
    }

    public function destination(Course $target, string $path, int $import): string
    {
        return $this->files->prefix($target).'licensed-media/'.$import.'/'.hash('sha256', $path).'.enc';
    }

    public function read(Course $course, string $path, SchoolStorageSetting $settings, bool $requireProtected = true): string
    {
        if (! $this->storage->authorizedPath($path, $this->files->prefix($course)) || ($requireProtected && ! $this->protectedPath($path))) {
            throw new MediaUnavailable;
        }
        $stream = $this->storage->perform(fn () => $this->storage->disk($settings)->readStream($path));
        if (! is_resource($stream)) {
            throw new MediaUnavailable;
        }
        try {
            $limit = $this->protectedPath($path) ? self::MAX_BYTES * 2 : self::MAX_BYTES;
            $bytes = stream_get_contents($stream, $limit + 1);
            if (! $bytes || strlen($bytes) > $limit) {
                throw new MediaUnavailable;
            }
            if ($this->protectedPath($path)) {
                $bytes = Crypt::decryptString($bytes);
            }
            if (strlen($bytes) > self::MAX_BYTES || (@getimagesizefromstring($bytes)['mime'] ?? null) !== 'image/webp') {
                throw new MediaUnavailable;
            }

            return $bytes;
        } catch (DecryptException) {
            throw new MediaUnavailable;
        } finally {
            fclose($stream);
        }
    }
}
