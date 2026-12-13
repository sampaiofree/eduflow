<?php

namespace App\Jobs;

use App\Services\SchoolStorage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;

class DeleteLeadCertificateFiles implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @param list<string> $paths */
    public function __construct(public int $schoolId, public int $storageVersion, public array $paths) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [30, 120, 600, 1800];
    }

    public function handle(SchoolStorage $storage): void
    {
        $storage->serialized($this->schoolId, function () use ($storage): void {
            $settings = $storage->requireSettings($this->schoolId);
            if ($settings->version !== $this->storageVersion) {
                throw new RuntimeException('O armazenamento mudou antes da limpeza dos certificados.');
            }
            foreach ($this->paths as $path) {
                if (! $storage->authorizedPath($path, 'schools/'.$this->schoolId.'/courses/') || ! str_contains($path, '/certificate-issuance/issued/')) {
                    throw new RuntimeException('Arquivo fora do diretório de certificados emitidos.');
                }
                if (! $storage->perform(fn (): bool => $storage->disk($settings)->delete($path))) {
                    throw new RuntimeException('Não foi possível remover o arquivo do certificado.');
                }
            }
        });
    }
}
