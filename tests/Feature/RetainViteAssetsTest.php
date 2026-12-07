<?php

use Illuminate\Support\Facades\Storage;
use League\Flysystem\UnableToCreateDirectory;

test('new builds restore archived Vite assets and keep the current manifest', function (): void {
    $archive = Storage::fake('vite-assets');
    $build = Storage::fake('vite-build');
    app()->usePublicPath($build->path(''));
    $build->put('build/assets/app-First123.css', '.old {}');
    $build->put('build/manifest.json', '{"resources/css/app.css":{"file":"assets/app-First123.css"}}');
    $this->artisan('eduflow:retain-vite-assets')->assertSuccessful();

    $build->delete('build/assets/app-First123.css');
    $build->put('build/assets/app-Second12.css', '.new {}');
    $build->put('build/assets/inter-Current1.woff2', 'font bytes');
    $manifest = '{"resources/css/app.css":{"file":"assets/app-Second12.css","assets":["assets/inter-Current1.woff2"]}}';
    $build->put('build/manifest.json', $manifest);
    $archive->put('vite/assets/unversioned.js', 'unversioned');

    $this->artisan('eduflow:retain-vite-assets')->assertSuccessful();

    expect($build->get('build/assets/app-First123.css'))->toBe('.old {}')
        ->and($build->get('build/assets/app-Second12.css'))->toBe('.new {}')
        ->and($build->get('build/manifest.json'))->toBe($manifest);
    $archive->assertExists(['vite/assets/app-First123.css', 'vite/assets/app-Second12.css', 'vite/assets/inter-Current1.woff2']);
    $build->assertMissing('build/assets/unversioned.js');
});

test('an incomplete Vite build fails before writing to the archive', function (): void {
    $archive = Storage::fake('vite-assets');
    $build = Storage::fake('vite-build');
    app()->usePublicPath($build->path(''));
    $build->put('build/manifest.json', '{"resources/css/app.css":{"file":"assets/app-Missing1.css"}}');
    $archive->put('vite/assets/app-First123.css', '.old {}');

    $this->artisan('eduflow:retain-vite-assets')->assertFailed();

    expect($archive->files('vite/assets'))->toBe(['vite/assets/app-First123.css']);
    $build->assertMissing('build/assets/app-First123.css');
});

test('a failed archive write stops the build', function (): void {
    $archive = Storage::fake('vite-assets');
    $build = Storage::fake('vite-build');
    app()->usePublicPath($build->path(''));
    $archive->put('vite/assets', 'blocked directory');
    $build->put('build/assets/app-First123.css', '.old {}');
    $build->put('build/manifest.json', '{"resources/css/app.css":{"file":"assets/app-First123.css"}}');

    expect(fn () => $this->artisan('eduflow:retain-vite-assets')->run())
        ->toThrow(UnableToCreateDirectory::class);
});
