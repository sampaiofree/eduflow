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

    public function publicImageVersion(string $path, SchoolStorageSetting $settings): string
    {
        return hash('sha256', 'revalidate-v1|'.$this->imageSourceVersion($path, $settings));
    }

    public function imageSourceVersion(string $path, SchoolStorageSetting $settings): string
    {
        return hash('sha256', $settings->id.'|'.$settings->version.'|'.$path);
    }

    public function validatePath(string $path, Course|School $owner, string $type): void
    {
        $schoolId = $owner instanceof School ? $owner->id : $owner->school_id;
        $invalid = fn (): ValidationException => ValidationException::withMessages(['file' => 'O arquivo não pertence a este cadastro ou não está disponível.']);
        if (! $this->storage->authorizedPath($path, $this->prefix($owner))) {
            throw $invalid();
        }

        try {
            if ($type === 'material-page' && $owner instanceof Course && app(LicensedMaterialMedia::class)->protectedPath($path)) {
                $media = app(LicensedMaterialMedia::class);
                $media->read($owner, $path, $media->shared($path) ? $this->storage->requireBrand($schoolId) : $this->storage->requireSettings($schoolId));

                return;
            }
            $metadata = $this->storage->metadata($type === 'image' ? $this->storage->requireBrand($schoolId) : $this->storage->requireSettings($schoolId), $path);
            $mimeTypes = match ($type) {
                'pdf' => ['application/pdf'],
                'material-page' => ['image/webp'],
                default => self::IMAGE_MIMES,
            };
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

    /**
     * @param callable(
     *     callable(UploadedFile, string): string,
     *     callable(UploadedFile|string, string, bool=): array{path: string, thumbnail: string, cover_variants: array{source: string, files: list<array{width: int, height: int, path: string}>}},
     *     callable(Course, UploadedFile): string
     * ): mixed $operation
     */
    public function withUploads(Course|School $owner, callable $operation): mixed
    {
        $schoolId = $owner instanceof School ? $owner->id : $owner->school_id;
        $paths = [];
        $settings = null;

        try {
            return $this->storage->serialized($schoolId, function () use ($schoolId, $owner, $operation, &$settings, &$paths): mixed {
                $store = function (UploadedFile $file, string $folder) use ($schoolId, $owner, &$settings, &$paths): string {
                    try {
                        $settings ??= $folder === 'pdfs' ? $this->storage->requireSettings($schoolId) : $this->storage->requireBrand($schoolId);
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
                        $this->storage->track($settings, $path, $file->getSize(), deferQuota: true);

                        return $path;
                    } finally {
                        if ($file instanceof TemporaryUploadedFile) {
                            $file->delete();
                        }
                    }
                };
                $optimize = function (UploadedFile|string $source, string $folder, bool $intermediateCoverOnly = false) use ($schoolId, $owner, &$settings, &$paths): array {
                    $settings ??= $this->storage->requireBrand($schoolId);
                    $disk = $this->storage->disk($settings);
                    try {
                        if ($source instanceof UploadedFile) {
                            $this->validateFile($source, 'image');
                            $stream = $source instanceof TemporaryUploadedFile ? $source->readStream() : fopen($source->getPathname(), 'rb');
                        } else {
                            abort_unless($this->storage->authorizedPath($source, $this->prefix($owner)), 422);
                            $stream = $this->storage->perform(fn () => $disk->readStream($source));
                        }
                        if (! is_resource($stream)) {
                            throw new MediaUnavailable;
                        }
                        try {
                            $limit = config('eduflow.image_max_kb') * 1024;
                            $bytes = stream_get_contents($stream, $limit + 1);
                            if ($bytes === false || strlen($bytes) > $limit) {
                                throw ValidationException::withMessages(['file' => 'A imagem excede o tamanho permitido.']);
                            }
                        } finally {
                            fclose($stream);
                        }
                        $variants = [];
                        $images = app(CourseImageEncoder::class)->encode($bytes, $folder === 'certificates', $intermediateCoverOnly);
                        if (($owner instanceof School && $owner->partner_since) || ($owner instanceof Course && $folder === 'testimonials' && $owner->school->partner_since)) {
                            $images = array_slice($images, -1, 1, true);
                        }
                        foreach ($images as $width => $encoded) {
                            $path = $this->prefix($owner).$folder.'/'.Str::uuid().'.webp';
                            $paths[] = $path;
                            if (! $this->storage->perform(fn () => $disk->put($path, $encoded, ['ContentType' => 'image/webp', 'CacheControl' => SchoolStorage::PUBLIC_CACHE_CONTROL]))) {
                                throw new MediaUnavailable;
                            }
                            $this->storage->track($settings, $path, strlen($encoded), deferQuota: true);
                            $variants[] = ['width' => $width, 'height' => getimagesizefromstring($encoded)[1], 'path' => $path];
                        }
                        if ($variants === []) {
                            throw ValidationException::withMessages(['file' => 'As dimensões da imagem não permitem gerar a variante solicitada.']);
                        }

                        $path = $variants[array_key_last($variants)]['path'];

                        return ['path' => $path, 'thumbnail' => $variants[0]['path'], 'cover_variants' => ['source' => $this->imageSourceVersion($path, $settings), 'files' => $variants]];
                    } finally {
                        if ($source instanceof TemporaryUploadedFile) {
                            $source->delete();
                        }
                    }
                };

                $storeCertificateTemplate = function (Course|School $course, UploadedFile $file) use ($schoolId, &$settings, &$paths): string {
                    $media = app(CertificateMedia::class);
                    $settings ??= $this->storage->requireBrand($schoolId);
                    $bytes = $media->templateBytes($file);
                    app(CertificateRenderer::class)->image($bytes);
                    $path = $media->path($course, 'templates');
                    $paths[] = $path;
                    $media->write($settings, $path, $bytes, deferQuota: true);
                    if ($file instanceof TemporaryUploadedFile) {
                        $file->delete();
                    }

                    return $path;
                };

                $result = $operation($store, $optimize, $storeCertificateTemplate);
                if (($owner instanceof School ? $owner : $owner->school)->partner_since) {
                    $this->storage->reconcileBrand($owner, $paths !== [] && $settings->school_id !== $schoolId);
                }

                return $result;
            });
        } catch (Throwable $exception) {
            if ($paths !== []) {
                try {
                    $this->storage->deleteUncommitted($settings->school_id, $settings->version, $paths);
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
            if (! $this->storage->perform(fn () => $disk->writeStream($path, $stream, ['ContentType' => $mime, 'CacheControl' => SchoolStorage::PUBLIC_CACHE_CONTROL]))) {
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
