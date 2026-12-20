<?php

namespace App\Jobs;

use App\Services\LicenseImport;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class CopyLicensedCourse implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 1500;

    public function __construct(public int $importId) {}

    public function handle(LicenseImport $import): void
    {
        $import->run($this->importId);
    }
}
