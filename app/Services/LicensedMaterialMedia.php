<?php

namespace App\Services;

use App\Models\Content;
use App\Models\ContentPage;
use App\Models\Course;
use App\Models\SchoolStorageSetting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use JsonException;

class LicensedMaterialMedia
{
    private const int MAX_BYTES = 16 * 1024 * 1024;

    private const array VARIANTS = ['image_path', 'thumbnail_path', 'reading_path'];

    public function __construct(private SchoolStorage $storage, private CourseFiles $files) {}

    public function shared(?string $path): bool
    {
        return $path && str_contains($path, '/shared-material/');
    }

    /** @return array{image_path: string, thumbnail_path: ?string, reading_path: ?string} */
    public function sharedPaths(Course $target, array $item, array $hashes, int $position): array
    {
        $paths = [];
        // Páginas idênticas precisam de caminhos locais distintos, mesmo lendo o mesmo objeto protegido.
        $prefix = $this->files->prefix($target).$position.'/';
        foreach (self::VARIANTS as $field) {
            $paths[$field] = isset($hashes[$field]) ? $prefix.$this->sharedSuffix($item, $hashes[$field]) : null;
        }

        return $paths;
    }

    private function fingerprint(Course $source, SchoolStorageSetting $settings, ContentPage $page, array $item): string
    {
        if ($source->school_id !== $settings->school_id || $page->school_id !== $source->school_id || $page->content_id !== $item['content_id']) {
            throw new MediaUnavailable;
        }

        return hash('sha256', json_encode([
            $settings->id, $settings->version, $source->id, $item['source_key'], $item['revision'], $page->only(self::VARIANTS),
        ], JSON_THROW_ON_ERROR));
    }

    /** @return array<string, string>|null */
    public function preparedHashes(Course $source, SchoolStorageSetting $settings, ContentPage $page, array $item): ?array
    {
        $prepared = $page->shared_material;
        if (($prepared['fingerprint'] ?? null) !== $this->fingerprint($source, $settings, $page, $item) || ! $page->image_path) {
            return null;
        }
        $hashes = [];
        foreach (array_filter($page->only(self::VARIANTS)) as $field => $path) {
            $hash = $prepared['hashes'][$field] ?? null;
            if (! is_string($hash) || ! preg_match('/^[a-f0-9]{64}$/D', $hash)) {
                return null;
            }
            $hashes[$field] = $hash;
        }

        return $hashes;
    }

    /** @return array<string, string> */
    public function preparePage(Course $source, SchoolStorageSetting $settings, ContentPage $page, array $item): array
    {
        if ($hashes = $this->preparedHashes($source, $settings, $page, $item)) {
            return $hashes;
        }
        $paths = $page->only(self::VARIANTS);
        $fingerprint = $this->fingerprint($source, $settings, $page, $item);

        return Cache::lock('catalog-page:'.$page->id, 210)->block(30, function () use ($source, $settings, $page, $item, $paths, $fingerprint): array {
            $current = $page->fresh();
            if (! $current || $current->content_id !== $page->content_id || $current->only(self::VARIANTS) !== $paths) {
                throw new MediaUnavailable;
            }
            if ($hashes = $this->preparedHashes($source, $settings, $current, $item)) {
                return $hashes;
            }
            $hashes = [];
            $files = [];
            foreach (array_filter($paths) as $field => $path) {
                $hashes[$field] = $files[$path] ??= $this->protect($source, $settings, $path, $item);
            }
            DB::table('content_pages')->where('id', $page->id)->where('content_id', $page->content_id)
                ->where($paths)->update(['shared_material' => json_encode(compact('fingerprint', 'hashes'), JSON_THROW_ON_ERROR)]);

            return $hashes;
        });
    }

    private function sharedSuffix(array $item, string $hash): string
    {
        return 'shared-material/'.$item['source_key'].'/'.$item['revision'].'/'.$hash.'.enc';
    }

    private function protect(Course $source, SchoolStorageSetting $settings, string $path, array $item): string
    {
        $bytes = $this->read($source, $path, $settings, false);
        $hash = hash('sha256', $bytes);
        $object = 'official/'.$this->sharedSuffix($item, $hash);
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

        return $hash;
    }

    private function officialOrigins(Course $course): Builder
    {
        return DB::table('licensed_contents as c')->join('course_licenses as l', 'l.id', '=', 'c.course_license_id')
            ->join('school_licenses as s', 's.id', '=', 'l.school_license_id')
            ->where('c.course_id', $course->id)->where('l.course_id', $course->id)->where('s.licensee_school_id', $course->school_id)
            ->where('s.producer_school_id', app(SchoolCapabilities::class)->officialSchoolId());
    }

    public function authorized(Course $course, string $path): bool
    {
        if (! preg_match('~/shared-material/([^/]+)/([a-f0-9]{64})/[a-f0-9]{64}\.enc$~', $path, $match)) {
            return false;
        }

        return $this->officialOrigins($course)->join('content_pages as p', 'p.content_id', '=', 'c.content_id')
            ->where('c.source_key', $match[1])->where('c.source_revision', $match[2])
            ->where(fn ($q) => $q->where('p.image_path', $path)->orWhere('p.reading_path', $path)->orWhere('p.thumbnail_path', $path))->exists();
    }

    /** @param Collection<int, ContentPage> $pages */
    public function sharedOrigin(Course $course, Content $content, Collection $pages): ?object
    {
        $origin = $this->officialOrigins($course)->where('c.content_id', $content->id)
            ->first(['c.source_key', 'c.source_revision', 's.producer_school_id']);

        return $origin && $this->matchesOrigin($course, $content, $pages, $origin) ? $origin : null;
    }

    /** @param Collection<int, ContentPage> $pages */
    public function matchesOrigin(Course $course, Content $content, Collection $pages, object $origin): bool
    {
        if ($pages->isEmpty() || $content->school_id !== $course->school_id || $content->course_id !== $course->id) {
            return false;
        }
        $prefix = $this->files->prefix($course);
        foreach ($pages as $page) {
            if ($page->school_id !== $course->school_id || $page->content_id !== $content->id
                || ! $this->storage->authorizedPath($page->image_path, $prefix)
                || ! preg_match('~^\d+/shared-material/([^/]+)/([a-f0-9]{64})/[a-f0-9]{64}\.enc\z~', substr($page->image_path, strlen($prefix)), $match)
                || $match[1] !== $origin->source_key || $match[2] !== $origin->source_revision) {
                return false;
            }
        }

        return true;
    }

    /** @param Collection<int, ContentPage> $pages */
    public function validateSharedWorkbook(Course $course, Content $content, Collection $pages): void
    {
        $origin = $this->sharedOrigin($course, $content, $pages);
        $settings = $this->storage->requireBrand($course->school_id);
        $invalid = fn (): ValidationException => ValidationException::withMessages(['pages' => "Não foi possível validar a apostila “{$content->title}”. Confira a versão e os arquivos antes de publicar."]);
        if (! $origin || $origin->producer_school_id !== $settings->school_id) {
            throw $invalid();
        }
        $snapshot = DB::table('partner_revisions')->where('content_id', $content->id)
            ->where('source_key', $origin->source_key)->where('revision', $origin->source_revision)->latest('id')->value('snapshot');
        if ($snapshot === null) {
            foreach ($pages as $page) {
                $this->files->validatePath($page->image_path, $course, 'material-page');
            }

            return;
        }

        try {
            $revision = json_decode(Crypt::decryptString($snapshot), true, flags: JSON_THROW_ON_ERROR);
            $paths = $pages->pluck('image_path')->all();
            if ($paths !== array_column($revision['pages'] ?? [], 'image_path')) {
                throw $invalid();
            }
            $directory = 'official/shared-material/'.$origin->source_key.'/'.$origin->source_revision;
            $objects = array_map(fn (string $path): string => $directory.'/'.basename($path), $paths);
            $available = $this->storage->perform(fn (): array => $this->storage->diskForPath($settings, $objects[0])->files($directory));
            if (array_diff($objects, $available)) {
                throw $invalid();
            }
        } catch (DecryptException|JsonException) {
            throw $invalid();
        } catch (MediaUnavailable) {
            throw ValidationException::withMessages(['file' => MediaUnavailable::MESSAGE]);
        }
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
            $path = 'official'.substr($path, strpos($path, '/shared-material/'));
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
