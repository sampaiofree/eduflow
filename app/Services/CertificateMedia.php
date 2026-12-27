<?php

namespace App\Services;

use App\Models\Course;
use App\Models\School;
use App\Models\SchoolStorageSetting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use SensitiveParameter;

class CertificateMedia
{
    public const array TEMPLATE_MIMES = ['image/jpeg', 'image/png'];

    public const int MAX_PNG_BYTES = 24 * 1024 * 1024;

    public const array RESPONSE_HEADERS = [
        'Content-Type' => 'image/png',
        'Cache-Control' => 'private, no-store',
        'X-Content-Type-Options' => 'nosniff',
        'X-Robots-Tag' => 'noindex',
    ];

    public function __construct(private SchoolStorage $storage, private CourseFiles $files) {}

    public function path(Course|School $course, string $folder): string
    {
        return $this->prefix($course, $folder).Str::uuid().'.enc';
    }

    public function templateBytes(UploadedFile $file): string
    {
        $this->files->validateFile($file, 'image');
        $stream = $file instanceof TemporaryUploadedFile ? $file->readStream() : fopen($file->getPathname(), 'rb');
        if (! is_resource($stream)) {
            throw ValidationException::withMessages(['layout_map' => 'Não foi possível ler a arte enviada.']);
        }

        try {
            $limit = (int) config('eduflow.image_max_kb') * 1024;
            $bytes = stream_get_contents($stream, $limit + 1);
            if (! $bytes || strlen($bytes) > $limit
                || ! in_array(@getimagesizefromstring($bytes)['mime'] ?? null, self::TEMPLATE_MIMES, true)) {
                throw ValidationException::withMessages(['layout_map' => 'Envie uma arte PNG ou JPEG de até '.intdiv($limit, 1024 * 1024).' MiB.']);
            }

            return $bytes;
        } finally {
            fclose($stream);
        }
    }

    public function write(SchoolStorageSetting $settings, string $path, #[SensitiveParameter] string $bytes, bool $deferQuota = false): void
    {
        if (strlen($bytes) > self::MAX_PNG_BYTES) {
            throw ValidationException::withMessages(['layout_map' => 'O PNG excede 24 MiB. Use uma arte base mais leve.']);
        }

        $disk = $this->storage->disk($settings);
        $payload = Crypt::encryptString($bytes);
        if (! $this->storage->perform(fn (): bool => $disk->put($path, $payload, [
            'ContentType' => 'application/octet-stream',
            'CacheControl' => 'private, no-store',
        ]))) {
            throw new MediaUnavailable;
        }
        $this->storage->track($settings, $path, strlen($payload), str_contains($path, '/issued/') ? 'issued' : 'brand', $deferQuota);
    }

    public function read(Course|School $course, ?string $path, string $folder, ?SchoolStorageSetting $settings = null): string
    {
        abort_unless($this->storage->authorizedPath($path, $this->prefix($course, $folder)) && str_ends_with($path, '.enc'), 404);
        $settings ??= $this->storage->brand(($course instanceof School ? $course->id : $course->school_id)) ?? throw new MediaUnavailable;
        $disk = $this->storage->disk($settings);
        $stream = $this->storage->perform(fn () => $disk->readStream($path));
        if (! is_resource($stream)) {
            throw new MediaUnavailable;
        }

        try {
            $limit = self::MAX_PNG_BYTES * 2;
            $payload = stream_get_contents($stream, $limit + 1);
            if (! $payload || strlen($payload) > $limit) {
                throw new MediaUnavailable;
            }

            return Crypt::decryptString($payload);
        } catch (DecryptException) {
            throw new MediaUnavailable;
        } finally {
            fclose($stream);
        }
    }

    private function prefix(Course|School $course, string $folder): string
    {
        return ($course instanceof School ? 'schools/'.$course->id.'/' : $this->files->prefix($course)).'certificate-issuance/'.$folder.'/';
    }
}
