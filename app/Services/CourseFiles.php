<?php

namespace App\Services;

use App\Models\Course;
use App\Models\School;
use App\Models\SchoolStorageSetting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Symfony\Component\HttpFoundation\File\File;
use Throwable;

class CourseFiles
{
    public const array IMAGE_MIMES = ['image/jpeg', 'image/png', 'image/webp'];

    public function __construct(private SchoolStorage $storage) {}

    public function prefix(Course|School $owner): string
    {
        return $owner instanceof School
            ? 'schools/'.$owner->id.'/brand/'
            : 'schools/'.$owner->school_id.'/courses/'.$owner->id.'/';
    }

    public function validatePath(string $path, Course|School $owner, string $type): void
    {
        $schoolId = $owner instanceof School ? $owner->id : $owner->school_id;
        $invalid = fn (): ValidationException => ValidationException::withMessages(['file' => 'O arquivo não pertence a este cadastro ou não está disponível.']);
        if (! $this->storage->authorizedPath($path, $this->prefix($owner))) {
            throw $invalid();
        }

        try {
            $metadata = $this->storage->metadata($this->storage->requireSettings($schoolId), $path);
            $mimeTypes = $type === 'pdf' ? ['application/pdf'] : self::IMAGE_MIMES;
            $maxSize = config($type === 'pdf' ? 'eduflow.pdf_max_kb' : 'eduflow.image_max_kb') * 1024;
            if (! $metadata || ! in_array($metadata['mime'], $mimeTypes, true) || $metadata['size'] > $maxSize) {
                throw $invalid();
            }
        } catch (MediaUnavailable) {
            throw ValidationException::withMessages(['file' => MediaUnavailable::MESSAGE]);
        }
    }

    public function validateFile(File $file, string $type): void
    {
        $rules = $type === 'pdf'
            ? ['required', 'file', 'mimetypes:application/pdf', 'extensions:pdf', 'max:'.config('eduflow.pdf_max_kb')]
            : ['required', 'file', 'image', 'mimetypes:'.implode(',', self::IMAGE_MIMES), 'extensions:jpg,jpeg,png,webp', 'max:'.config('eduflow.image_max_kb')];
        Validator::make(['file' => $file], ['file' => $rules], ['file.mimetypes' => 'Formato de arquivo inválido.', 'file.max' => 'O arquivo ultrapassa o tamanho permitido.'])->validate();
    }

    public function store(UploadedFile $file, Course|School $owner, string $folder = 'pdfs'): string
    {
        return $this->withUploads($owner, fn (callable $store): string => $store($file, $folder));
    }

    /** @param callable(callable(UploadedFile, string): string): mixed $operation */
    public function withUploads(Course|School $owner, callable $operation): mixed
    {
        $schoolId = $owner instanceof School ? $owner->id : $owner->school_id;
        $paths = [];
        $settings = null;

        try {
            return $this->storage->serialized($schoolId, function () use ($schoolId, $owner, $operation, &$settings, &$paths): mixed {
                return $operation(function (UploadedFile $file, string $folder) use ($schoolId, $owner, &$settings, &$paths): string {
                    try {
                        $settings ??= $this->storage->requireSettings($schoolId);
                        $type = $folder === 'pdfs' ? 'pdf' : 'image';
                        $this->validateFile($file, $type);
                        $mime = $file->getMimeType();
                        $extension = match ($mime) {
                            'application/pdf' => 'pdf',
                            'image/jpeg' => 'jpg',
                            'image/png' => 'png',
                            'image/webp' => 'webp',
                        };
                        $path = $this->prefix($owner).($owner instanceof Course ? $folder.'/' : '').Str::uuid().'.'.$extension;
                        $paths[] = $path;
                        $this->upload($settings, $file, $path, $mime);

                        return $path;
                    } finally {
                        if ($file instanceof TemporaryUploadedFile) {
                            $file->delete();
                        }
                    }
                });
            });
        } catch (Throwable $exception) {
            if ($paths !== []) {
                try {
                    $this->storage->deleteUncommitted($schoolId, $settings->version, $paths);
                } catch (Throwable) {
                    Log::warning('Falha ao limpar upload incompleto', ['school_id' => $schoolId]);
                }
            }

            if ($exception instanceof MediaUnavailable) {
                throw ValidationException::withMessages(['file' => MediaUnavailable::MESSAGE]);
            }

            throw $exception;
        }
    }

    private function upload(SchoolStorageSetting $settings, UploadedFile $file, string $path, string $mime): void
    {
        $disk = $this->storage->disk($settings);
        $stream = $file instanceof TemporaryUploadedFile ? $file->readStream() : fopen($file->getPathname(), 'rb');
        if (! is_resource($stream)) {
            throw ValidationException::withMessages(['file' => 'Não foi possível ler o arquivo enviado.']);
        }

        try {
            if (! $this->storage->perform(fn () => $disk->writeStream($path, $stream, ['ContentType' => $mime, 'CacheControl' => 'private, no-store']))) {
                throw new MediaUnavailable;
            }
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    /** @return array{name: string, size: int, type: ?string, url: string} */
    public function previewFile(string $path, string $url): array
    {
        return [
            'name' => basename($path),
            'size' => 0,
            'type' => match (pathinfo($path, PATHINFO_EXTENSION)) {
                'pdf' => 'application/pdf',
                'jpg', 'jpeg' => 'image/jpeg',
                'png' => 'image/png',
                'webp' => 'image/webp',
                default => null,
            },
            'url' => $url,
        ];
    }
}
