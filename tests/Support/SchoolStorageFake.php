<?php

namespace Tests\Support;

use App\Models\SchoolStorageSetting;
use App\Services\SchoolStorage;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;

class SchoolStorageFake extends SchoolStorage
{
    private ?FilesystemAdapter $disk = null;

    private array $legacyDisks = [];

    public function disk(): FilesystemAdapter
    {
        $this->requireReady();

        return $this->disk ??= Storage::fake('r2_media', ['throw' => true]);
    }

    public function replaceDisk(FilesystemAdapter $disk): void
    {
        $this->disk = $disk;
    }

    public function legacyDisk(SchoolStorageSetting $settings): FilesystemAdapter
    {
        return $this->legacyDisks[$settings->id] ??= Storage::fake('legacy-r2-'.$settings->id, ['throw' => true]);
    }
}
