<?php

namespace App\Services;

use App\Models\Course;
use App\Models\SchoolStorageSetting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class LicensedMaterialMedia
{
    private const int MAX_BYTES = 16 * 1024 * 1024;

    public function __construct(private SchoolStorage $storage, private CourseFiles $files) {}

    public function shared(?string $path): bool
    {
        return $path && str_contains($path, '/shared-material/');
    }

    public function share(Course $source, Course $target, SchoolStorageSetting $settings, string $path, array $item): string
    {
        $bytes = $this->read($source, $path, $settings, false);
        $suffix = 'shared-material/'.$item['source_key'].'/'.$item['revision'].'/'.hash('sha256', $bytes).'.enc';
        $object = 'official/'.$suffix;
        $disk = $this->storage->diskForPath($settings, $path);
        if (! $this->storage->perform(fn (): bool => $disk->fileExists($object))) {
            $payload = Crypt::encryptString($bytes);
            if (! $this->storage->perform(fn (): bool => $disk->put($object, $payload, ['ContentType' => 'application/octet-stream', 'CacheControl' => 'private, no-store', 'visibility' => 'private']))) {
                throw new MediaUnavailable;
            }
        }
        if ($this->bytes($object, $settings) !== $bytes) {
            throw new MediaUnavailable;
        }

        return $this->files->prefix($target).$suffix;
    }

    public function authorized(Course $course, string $path): bool
    {
        if (! preg_match('~/shared-material/([^/]+)/([a-f0-9]{64})/[a-f0-9]{64}\.enc$~', $path, $match)) {
            return false;
        }

        return DB::table('licensed_contents as c')->join('course_licenses as l', 'l.id', '=', 'c.course_license_id')
            ->join('school_licenses as s', 's.id', '=', 'l.school_license_id')->join('content_pages as p', 'p.content_id', '=', 'c.content_id')
            ->where('c.course_id', $course->id)->where('l.course_id', $course->id)->where('s.licensee_school_id', $course->school_id)
            ->where('s.producer_school_id', app(SchoolCapabilities::class)->officialSchoolId())
            ->where('c.source_key', $match[1])->where('c.source_revision', $match[2])
            ->where(fn ($q) => $q->where('p.image_path', $path)->orWhere('p.reading_path', $path)->orWhere('p.thumbnail_path', $path))->exists();
    }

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
        if ($this->shared($path)) {
            if (! $this->authorized($course, $path) || $settings->school_id !== app(SchoolCapabilities::class)->officialSchoolId()) {
                throw new MediaUnavailable;
            }
            $path = 'official/'.substr($path, strlen($this->files->prefix($course)));
            $bytes = $this->bytes($path, $settings);
            if (hash('sha256', $bytes) !== basename($path, '.enc')) {
                throw new MediaUnavailable;
            }

            return $bytes;
        }

        return $this->bytes($path, $settings);
    }

    private function bytes(string $path, SchoolStorageSetting $settings): string
    {
        $stream = $this->storage->perform(fn () => $this->storage->diskForPath($settings, $path)->readStream($path));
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
