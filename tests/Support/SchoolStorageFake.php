<?php

namespace Tests\Support;

use App\Models\SchoolStorageSetting;
use App\Services\SchoolStorage;
use DateTimeInterface;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;

class SchoolStorageFake extends SchoolStorage
{
    private array $disks = [];

    public function disk(SchoolStorageSetting $settings): FilesystemAdapter
    {
        $name = $settings->account_id.'-'.$settings->bucket;

        if (! isset($this->disks[$name])) {
            $disk = Storage::fake('r2-'.$name, ['throw' => true]);
            $disk->buildTemporaryUrlsUsing(
                fn (string $path, DateTimeInterface $expiration, array $options): string => 'https://'.$settings->account_id.'.r2.cloudflarestorage.com/'.$settings->bucket.'/'.$path.'?'.http_build_query(['expires' => $expiration->getTimestamp()] + array_map(
                    fn (mixed $value): mixed => $value instanceof DateTimeInterface ? $value->format(DATE_RFC7231) : $value,
                    $options,
                )),
            );
            $this->disks[$name] = $disk;
        }

        return $this->disks[$name];
    }

    public function replaceDisk(SchoolStorageSetting $settings, FilesystemAdapter $disk): void
    {
        $this->disks[$settings->account_id.'-'.$settings->bucket] = $disk;
    }

    public function metadata(SchoolStorageSetting $settings, string $path): ?array
    {
        $disk = $this->disk($settings);

        return $this->perform(fn (): ?array => $disk->fileExists($path)
            ? ['mime' => $disk->mimeType($path), 'size' => $disk->size($path)]
            : null);
    }
}
