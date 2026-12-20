<?php

namespace App\Services;

use App\Models\Content;
use App\Models\ContentPage;
use App\Models\Course;
use App\Models\SchoolStorageSetting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use League\Flysystem\FilesystemException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Throwable;

class MaterialPages
{
    public function __construct(private CourseFiles $files, private SchoolStorage $storage, private CourseImageEncoder $encoder) {}

    /** @return array{token: string, original_filename: string, width: int, height: int} */
    public function stage(Course $course, ?Content $content, string $edition, UploadedFile $file): array
    {
        Gate::authorize('update', $course);
        abort_if($content && ($content->course_id !== $course->id || $content->school_id !== $course->school_id), 404);

        try {
            $this->files->validateFile($file, 'image');
            $stream = $file instanceof TemporaryUploadedFile ? $file->readStream() : fopen($file->getPathname(), 'rb');
            if (! is_resource($stream)) {
                throw $this->invalid('Não foi possível ler a imagem enviada.');
            }
            try {
                $limit = (int) config('eduflow.image_max_kb') * 1024;
                $bytes = stream_get_contents($stream, $limit + 1);
            } finally {
                fclose($stream);
            }
            if (! is_string($bytes) || strlen($bytes) > $limit) {
                throw $this->invalid('O arquivo ultrapassa o tamanho permitido.');
            }
            $encoded = $this->encoder->encodePage($bytes);
            $name = basename(str_replace('\\', '/', $file->getClientOriginalName()));
            $name = Str::limit(preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?: 'Página', 255, '');
        } catch (FilesystemException|FileException) {
            throw $this->invalid('Não foi possível ler a imagem enviada. Selecione o arquivo novamente.');
        } finally {
            if ($file instanceof TemporaryUploadedFile) {
                $file->delete();
            }
        }

        $settings = null;
        $base = $this->files->prefix($course).'material-pages/'.Str::uuid();
        $paths = [
            'image_path' => $base.'.webp',
            'thumbnail_path' => $base.'-thumb.webp',
            'reading_path' => $encoded['reading'] === null ? null : $base.'-reading.webp',
        ];
        $files = array_filter($paths);
        $variants = ['image_path' => 'image', 'thumbnail_path' => 'thumbnail', 'reading_path' => 'reading'];
        try {
            $this->storage->serialized($course->school_id, function () use ($course, $encoded, $files, $variants, &$settings): void {
                $settings = $this->storage->requireSettings($course->school_id);
                $disk = $this->storage->disk($settings);
                foreach ($files as $variant => $path) {
                    if (! $this->storage->perform(fn () => $disk->put($path, $encoded[$variants[$variant]], ['ContentType' => 'image/webp', 'CacheControl' => SchoolStorage::PUBLIC_CACHE_CONTROL]))) {
                        throw new MediaUnavailable;
                    }
                }
            });
        } catch (MediaUnavailable) {
            if ($settings !== null) {
                try {
                    $this->storage->deleteUncommitted($course->school_id, $settings->version, array_values($files));
                } catch (Throwable $exception) {
                    report($exception);
                }
            }
            throw $this->invalid(MediaUnavailable::MESSAGE);
        }

        $page = ['original_filename' => $name, 'width' => $encoded['width'], 'height' => $encoded['height']];
        $token = Crypt::encrypt($page + $paths + [
            'user' => auth()->id(), 'school' => $course->school_id, 'course' => $course->id, 'content' => $content?->id,
            'edition' => $edition, 'storage_version' => $settings->version, 'expires' => now()->addMinutes((int) config('eduflow.material_stage_minutes'))->timestamp,
        ]);

        return ['token' => $token] + $page;
    }

    public function previewPath(Course $course, string $token): ?string
    {
        return $this->ticket($course, $token, $this->storage->settings($course->school_id))['thumbnail_path'] ?? null;
    }

    public function optimizeReadingPage(ContentPage $page): bool
    {
        $course = $page->content?->course;
        if (! $course || $page->reading_path !== null || app(LicensedMaterialMedia::class)->protectedPath($page->image_path)) {
            return false;
        }

        $prefix = $this->files->prefix($course);
        if ($page->school_id !== $course->school_id || ! $this->storage->authorizedPath($page->image_path, $prefix)) {
            throw new MediaUnavailable;
        }

        $settings = $this->storage->requireSettings($course->school_id);
        $disk = $this->storage->disk($settings);
        $stream = $this->storage->perform(fn () => $disk->readStream($page->image_path));
        if (! is_resource($stream)) {
            throw new MediaUnavailable;
        }
        try {
            $limit = (int) config('eduflow.image_max_kb') * 1024;
            $bytes = stream_get_contents($stream, $limit + 1);
        } finally {
            fclose($stream);
        }
        if (! is_string($bytes) || strlen($bytes) > $limit) {
            throw new MediaUnavailable;
        }

        $reading = $this->encoder->encodeReadingPage($bytes);
        if ($reading === null) {
            return false;
        }

        return $this->storage->serialized($course->school_id, function () use ($page, $course, $settings, $disk, $prefix, $reading): bool {
            $current = ContentPage::whereKey($page->id)->where('image_path', $page->image_path)->whereNull('reading_path')
                ->whereRelation('content', 'status', 'published');
            if (! $current->exists()) {
                return false;
            }
            if ($this->storage->settings($course->school_id)?->version !== $settings->version) {
                throw new MediaUnavailable;
            }

            $path = $prefix.'material-pages/'.Str::uuid().'-reading.webp';
            if (! $this->storage->perform(fn () => $disk->put($path, $reading, ['ContentType' => 'image/webp', 'CacheControl' => SchoolStorage::PUBLIC_CACHE_CONTROL]))) {
                throw new MediaUnavailable;
            }

            return $current->update(['reading_path' => $path]) === 1;
        });
    }

    /** @param list<array{id?: int, token?: string}> $rows */
    public function saveOrder(Course $course, Content $content, array $rows, string $edition, ?int $originalId): bool
    {
        Validator::make(['pages' => $rows], [
            'pages' => ['present', 'array', 'list', 'max:'.config('eduflow.material_max_pages')],
            'pages.*' => ['required', 'array:id,token'],
            'pages.*.id' => ['sometimes', 'integer', 'distinct'],
            'pages.*.token' => ['sometimes', 'string', 'max:4000', 'distinct:strict'],
        ])->validate();

        $existing = $content->pages()->get()->keyBy('id');
        $retained = [];
        $staged = [];
        $settings = null;
        $changed = count($rows) !== $existing->count();
        foreach ($rows as $index => $row) {
            $id = $row['id'] ?? null;
            $page = $id === null ? $content->pages()->make(['school_id' => $course->school_id]) : $existing->get($id);
            if (! $page || ($id === null && ! isset($row['token'])) || ($originalId === null && $id !== null)) {
                throw $this->invalid('Uma das páginas não pertence a esta apostila.');
            }
            if (isset($row['token'])) {
                $settings ??= $this->storage->requireSettings($course->school_id);
                $ticket = $this->ticket($course, $row['token'], $settings);
                if (! $ticket || $ticket['edition'] !== $edition || $ticket['content'] !== $originalId
                    || isset($staged[$ticket['image_path']]) || ContentPage::where('image_path', $ticket['image_path'])->exists()) {
                    throw $this->invalid('Uma das imagens expirou ou já foi usada. Reenvie a página para continuar.');
                }
                $staged[$ticket['image_path']] = true;
                $page->fill(array_intersect_key($ticket, array_flip(['image_path', 'thumbnail_path', 'reading_path', 'original_filename', 'width', 'height'])) + ['reading_path' => null]);
            }
            $page->sort_order = $index + 1;
            $changed = $changed || ! $page->exists || $page->isDirty();
            if (! $page->exists || $page->isDirty()) {
                $page->save();
            }
            $retained[] = $page->id;
        }
        $content->pages()->whereNotIn('id', $retained)->delete();
        $content->unsetRelation('pages');

        return $changed;
    }

    private function ticket(Course $course, string $token, ?SchoolStorageSetting $settings): ?array
    {
        try {
            $ticket = Crypt::decrypt($token);
        } catch (DecryptException) {
            return null;
        }
        if (! is_array($ticket) || ! $settings || ($ticket['user'] ?? null) !== auth()->id()
            || ($ticket['school'] ?? null) !== $course->school_id || ($ticket['course'] ?? null) !== $course->id
            || ($ticket['storage_version'] ?? null) !== $settings->version || ($ticket['expires'] ?? 0) <= now()->timestamp) {
            return null;
        }

        $prefix = $this->files->prefix($course).'material-pages/';
        if (! $this->storage->authorizedPath($ticket['image_path'] ?? null, $prefix)
            || ! $this->storage->authorizedPath($ticket['thumbnail_path'] ?? null, $prefix)
            || (isset($ticket['reading_path']) && ! $this->storage->authorizedPath($ticket['reading_path'], $prefix))) {
            return null;
        }

        return $ticket;
    }

    private function invalid(string $message): ValidationException
    {
        return ValidationException::withMessages(['pages' => $message]);
    }
}
