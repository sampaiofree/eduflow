<?php

namespace App\Services;

use App\Models\School;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Filesystem\FilesystemAdapter;
use RuntimeException;

class MediaMigration
{
    public function __construct(private SchoolStorage $storage, private MediaReferences $references) {}

    /** @return array<string, array{school: int, mime: string, size: int, sha256: string}> */
    public function inspect(): array
    {
        $destination = $this->storage->migrationDisk();
        $objects = [];
        foreach (School::lazyById() as $school) {
            $source = $this->source($school->id, $destination);
            foreach ($this->references->forSchool($school) as ['path' => $path, 'prefix' => $prefix]) {
                if (! $this->references->manages($this->storage, $school->id, $path) || ! $this->storage->authorizedPath($path, $prefix)) {
                    throw new RuntimeException('Referência de mídia inválida na escola '.$school->id.'.');
                }
                if (isset($objects[$path])) {
                    continue;
                }
                if (! $this->storage->perform(fn (): bool => $source->fileExists($path))) {
                    throw new RuntimeException('Arquivo referenciado ausente na origem: '.$path);
                }
                $bytes = $this->read($source, $path);
                $mime = $this->mime($path, $bytes);
                $hash = hash('sha256', $bytes);
                if ($source !== $destination && $this->storage->perform(fn (): bool => $destination->fileExists($path))
                    && ! hash_equals($hash, hash('sha256', $this->read($destination, $path)))) {
                    throw new RuntimeException('Conflito de conteúdo no destino: '.$path);
                }

                $objects[$path] = ['school' => $school->id, 'mime' => $mime, 'size' => strlen($bytes), 'sha256' => $hash];
            }
        }
        $this->storage->perform(function () use ($destination, $objects): void {
            foreach ($destination->getDriver()->listContents('', true) as $object) {
                if ($object->isFile() && ! isset($objects[$object->path()])) {
                    throw new RuntimeException('O destino contém um objeto sem referência aprovada: '.$object->path());
                }
            }
        });
        ksort($objects);

        return $objects;
    }

    /** @param array<string, array{school: int, mime: string, size: int, sha256: string}> $objects */
    public function fingerprint(array $objects): string
    {
        return hash('sha256', config('filesystems.disks.r2_media.endpoint').'|'.config('filesystems.disks.r2_media.bucket').'|'.json_encode($objects, JSON_THROW_ON_ERROR));
    }

    /** @param array<string, array{school: int, mime: string, size: int, sha256: string}> $objects */
    public function apply(array $objects): void
    {
        $destination = $this->storage->migrationDisk();
        $sources = [];
        foreach ($objects as $path => $object) {
            $source = $sources[$object['school']] ??= $this->source($object['school'], $destination);
            $bytes = $this->read($source, $path);
            if (! hash_equals($object['sha256'], hash('sha256', $bytes))) {
                throw new RuntimeException('O arquivo mudou após o inventário: '.$path);
            }

            $metadata = ['ContentType' => $object['mime'], 'CacheControl' => SchoolStorage::CACHE_CONTROL];
            if ($object['mime'] === 'application/pdf') {
                $metadata['ContentDisposition'] = 'inline';
            }
            if ($destination instanceof AwsS3V3Adapter && $source === $destination) {
                $bucket = config('filesystems.disks.r2_media.bucket');
                $this->storage->perform(fn () => $destination->getClient()->copyObject($metadata + [
                    'Bucket' => $bucket,
                    'Key' => $path,
                    'CopySource' => $bucket.'/'.$path,
                    'MetadataDirective' => 'REPLACE',
                ]));
            } elseif (! $this->storage->perform(fn (): bool => $destination->put($path, $bytes, $metadata))) {
                throw new MediaUnavailable;
            }

            if (! hash_equals($object['sha256'], hash('sha256', $this->read($destination, $path)))) {
                throw new RuntimeException('Falha na conferência do destino: '.$path);
            }
            if ($destination instanceof AwsS3V3Adapter) {
                $uploaded = $this->storage->perform(fn () => $destination->getClient()->headObject([
                    'Bucket' => config('filesystems.disks.r2_media.bucket'), 'Key' => $path,
                ]));
                foreach ($metadata as $field => $value) {
                    if ($uploaded[$field] !== $value) {
                        throw new RuntimeException('Metadados inesperados no destino: '.$path);
                    }
                }
            }
        }

        if ($this->inspect() !== $objects) {
            throw new RuntimeException('O inventário mudou durante a migração.');
        }
    }

    private function source(int $schoolId, FilesystemAdapter $destination): FilesystemAdapter
    {
        $settings = $this->storage->settings($schoolId);
        if ($settings === null || (
            config('filesystems.disks.r2_media.endpoint') === 'https://'.$settings->account_id.'.r2.cloudflarestorage.com'
            && config('filesystems.disks.r2_media.bucket') === $settings->bucket
        )) {
            return $destination;
        }

        return $this->storage->disk($settings);
    }

    private function read(FilesystemAdapter $disk, string $path): string
    {
        $stream = $this->storage->perform(fn () => $disk->readStream($path));
        if (! is_resource($stream)) {
            throw new MediaUnavailable;
        }
        try {
            $limit = (int) config(pathinfo($path, PATHINFO_EXTENSION) === 'pdf' ? 'eduflow.pdf_max_kb' : 'eduflow.image_max_kb') * 1024;
            $bytes = stream_get_contents($stream, $limit + 1);
        } finally {
            fclose($stream);
        }
        if (! is_string($bytes) || $bytes === '' || strlen($bytes) > $limit) {
            throw new RuntimeException('Tamanho inválido: '.$path);
        }

        return $bytes;
    }

    private function mime(string $path, string $bytes): string
    {
        $expected = match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'pdf' => 'application/pdf',
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            default => null,
        };
        $actual = $expected === 'application/pdf'
            ? (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes)
            : (@getimagesizefromstring($bytes)['mime'] ?? null);
        if ($expected === null || $expected !== $actual) {
            throw new RuntimeException('Tipo de arquivo fora da lista permitida: '.$path);
        }

        return $expected;
    }
}
