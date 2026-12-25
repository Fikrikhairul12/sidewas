<?php

use Symfony\Component\Process\Process;
use Tests\TestCase;

uses(TestCase::class);

test('shared navigation loading follows real page loads and leaves local actions available', function (): void {
    foreach (['layouts/app.blade.php', 'components/kunjungan/layout.blade.php'] as $layout) {
        expect(file_get_contents(resource_path('views/'.$layout)))->toContain('<x-navigation-loading />');
    }

    $manifest = json_decode(file_get_contents(public_path('build/manifest.json')), true, flags: JSON_THROW_ON_ERROR);
    $process = new Process(['node', base_path('tests/Unit/NavigationLoading.browser.mjs')], base_path());
    $process->setInput(json_encode([
        'css' => $manifest['resources/css/app.css']['file'],
        'js' => $manifest['resources/js/app.js']['file'],
        'indicator' => file_get_contents(resource_path('views/components/navigation-loading.blade.php')),
    ], JSON_THROW_ON_ERROR));
    $process->setTimeout(90);
    $process->run();

    expect($process->isSuccessful())->toBeTrue($process->getOutput().$process->getErrorOutput());
});
