<?php

use Illuminate\Support\Facades\File;

// The package suite has no Filament; the generated panel is checked here.
it('writes and registers the standalone support panel', function () {
    $dir = sys_get_temp_dir().'/copilot-panel-'.bin2hex(random_bytes(4));
    File::makeDirectory($dir.'/bootstrap', recursive: true);
    File::put($dir.'/bootstrap/providers.php', "<?php\n\nreturn [\n];\n");
    File::put($dir.'/.env', "GEMINI_API_KEY=\n");

    $app = app();
    $app->useAppPath($dir.'/app');
    $app->useBootstrapPath($dir.'/bootstrap');
    $app->useEnvironmentPath($dir);

    $published = File::exists(config_path('support-copilot.php'));

    try {
        $this->artisan('copilot:install', ['--admin' => 'standalone', '--no-migrate' => true, '--no-interaction' => true])
            ->assertSuccessful();

        $provider = $dir.'/app/Providers/Filament/SupportAdminPanelProvider.php';

        expect(File::get($provider))->toContain("->path('support-admin')")
            ->and(File::get($dir.'/bootstrap/providers.php'))->toContain('SupportAdminPanelProvider');

        require $provider;

        expect(class_exists($app->getNamespace().'Providers\\Filament\\SupportAdminPanelProvider', false))->toBeTrue();
    } finally {
        File::deleteDirectory($dir);

        if (! $published) {
            File::delete(config_path('support-copilot.php'));
        }
    }
});
