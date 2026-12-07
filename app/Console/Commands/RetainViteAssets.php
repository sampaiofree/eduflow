<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use JsonException;
use RuntimeException;

class RetainViteAssets extends Command
{
    protected $signature = 'eduflow:retain-vite-assets {--disk=vite-assets : Disco privado com o histórico dos builds}';

    protected $description = 'Arquiva o build Vite atual e restaura os assets versionados dos builds anteriores.';

    private const string ASSET_PATTERN = '~\Aassets/[a-zA-Z0-9_][a-zA-Z0-9_.-]*-[a-zA-Z0-9_-]{8}\.(?:css|js|woff2?)\z~';

    public function handle(): int
    {
        $build = public_path('build');
        $manifestPath = $build.'/manifest.json';
        if (! File::isFile($manifestPath)) {
            $this->error('Gere o build Vite antes de arquivar os assets.');

            return self::FAILURE;
        }

        try {
            $manifest = json_decode(File::get($manifestPath), true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $this->error('O manifesto do build Vite é inválido.');

            return self::FAILURE;
        }

        if (! is_array($manifest) || ! array_all($manifest, fn (mixed $entry): bool => is_array($entry))) {
            $this->error('O manifesto do build Vite é inválido.');

            return self::FAILURE;
        }

        $assets = collect($manifest)
            ->flatMap(fn (array $entry): array => [$entry['file'] ?? null, ...($entry['css'] ?? []), ...($entry['assets'] ?? [])])
            ->unique();
        if ($assets->isEmpty() || $assets->contains(fn (mixed $asset): bool => ! $this->isVersionedAsset($asset) || ! File::isFile($build.'/'.$asset))) {
            $this->error('O manifesto aponta para um asset ausente ou sem versionamento compatível.');

            return self::FAILURE;
        }

        $archive = Storage::disk((string) $this->option('disk'));
        foreach ($assets as $asset) {
            if (! $archive->put('vite/'.$asset, File::get($build.'/'.$asset))) {
                throw new RuntimeException('Falha ao arquivar '.$asset.'.');
            }
        }

        foreach ($archive->files('vite/assets') as $key) {
            $asset = substr($key, strlen('vite/'));
            if (! $this->isVersionedAsset($asset) || File::isFile($build.'/'.$asset)) {
                continue;
            }

            $contents = $archive->get($key);
            if ($contents === null) {
                throw new RuntimeException('Falha ao restaurar '.$asset.'.');
            }

            File::replace($build.'/'.$asset, $contents);
        }

        $this->info('Build Vite arquivado e assets anteriores restaurados.');

        return self::SUCCESS;
    }

    private function isVersionedAsset(mixed $asset): bool
    {
        return is_string($asset) && preg_match(self::ASSET_PATTERN, $asset) === 1;
    }
}
