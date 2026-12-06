<?php

namespace Tests\Support;

use App\Models\SchoolStorageSetting;
use App\Services\SchoolStorage;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;

class SchoolStorageFake extends SchoolStorage
{
    /** @var array<string, FilesystemAdapter> */
    private array $disks = [];

    public function disk(SchoolStorageSetting $settings): FilesystemAdapter
    {
        $name = $settings->account_id.'-'.$settings->bucket;

        return $this->disks[$name] ??= Storage::fake('r2-'.$name, ['throw' => true]);
    }

    public function replaceDisk(SchoolStorageSetting $settings, FilesystemAdapter $disk): void
    {
        $this->disks[$settings->account_id.'-'.$settings->bucket] = $disk;
    }
}
