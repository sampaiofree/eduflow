<?php

namespace App\Jobs;

use App\Services\MediaReferences;
use App\Services\MediaUnavailable;
use App\Services\SchoolStorage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class DeleteMediaObjects implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @param list<string> $paths */
    public function __construct(public int $schoolId, public string $storageVersion, public array $paths) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 120, 300, 600];
    }

    public function handle(SchoolStorage $storage, MediaReferences $references): void
    {
        $settings = $storage->settings($this->schoolId);
        if ($settings === null || $storage->version($settings) !== $this->storageVersion) {
            return;
        }

        $zone = config('eduflow.media_zone_id');
        $token = config('eduflow.media_purge_token');
        $host = parse_url($storage->baseUrl() ?? '', PHP_URL_HOST);
        $paths = array_values(array_filter($this->paths, fn (string $path): bool => $references->manages($storage, $this->schoolId, $path)));
        $deleted = $storage->serialized($this->schoolId, function () use ($storage, $references, $paths, $host, $zone, $token): array {
            $settings = $storage->settings($this->schoolId);
            if ($settings === null || $storage->version($settings) !== $this->storageVersion) {
                return [];
            }

            $unreferenced = $references->unreferenced($this->schoolId, $paths);
            if ($unreferenced === []) {
                return [];
            }
            if (! is_string($host) || ! is_string($zone) || ! preg_match('/\A[a-f0-9]{32}\z/i', $zone) || ! filled($token)) {
                throw new RuntimeException('Configure o domínio, a zona e o token de purge do CDN de mídia.');
            }
            if (! $storage->perform(fn (): bool => $storage->disk($settings)->delete($unreferenced))) {
                throw new MediaUnavailable;
            }

            return $unreferenced;
        });

        if ($deleted === []) {
            return;
        }

        $response = Http::withToken($token)->asJson()->connectTimeout(3)->timeout(10)->post(
            'https://api.cloudflare.com/client/v4/zones/'.$zone.'/purge_cache',
            ['prefixes' => array_map(fn (string $path): string => $host.'/'.$path, $deleted)],
        );
        if (! $response->successful() || $response->json('success') !== true) {
            throw new RuntimeException('O CDN de mídia não confirmou a invalidação (HTTP '.$response->status().').');
        }
    }
}
