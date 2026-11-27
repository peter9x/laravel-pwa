<?php

it('publishes the config, react helpers and default icons', function () {
    $this->artisan('pwa:install')->assertSuccessful();

    expect(config_path('pwa.php'))->toBeFile()
        ->and(resource_path('js/pwa/index.ts'))->toBeFile()
        ->and(resource_path('js/pwa/register.ts'))->toBeFile()
        ->and(resource_path('js/pwa/hooks/usePwaInstall.ts'))->toBeFile()
        ->and(resource_path('js/pwa/components/InstallPrompt.tsx'))->toBeFile()
        ->and(public_path('pwa/icon-512.png'))->toBeFile()
        ->and(public_path('pwa/icon-maskable-512.png'))->toBeFile();
});

it('patches the root view and the entry point', function () {
    file_put_contents(resource_path('views/app.blade.php'), "<html>\n    <head>\n        @inertiaHead\n    </head>\n</html>\n");
    file_put_contents(resource_path('js/app.tsx'), "import { createInertiaApp } from '@inertiajs/react';\n\ncreateInertiaApp({});\n");

    $this->artisan('pwa:install')->assertSuccessful();
    // Running it twice must not duplicate anything.
    $this->artisan('pwa:install')->assertSuccessful();

    $view = file_get_contents(resource_path('views/app.blade.php'));
    $entry = file_get_contents(resource_path('js/app.tsx'));

    expect($view)->toContain("        @inertiaHead\n        @pwaHead\n    </head>")
        ->and(substr_count($view, '@pwaHead'))->toBe(1)
        ->and($entry)->toStartWith("import { registerPwa } from './pwa';\n")
        ->and($entry)->toEndWith("\nregisterPwa();\n")
        ->and(substr_count($entry, 'registerPwa();'))->toBe(1);
});

it('leaves application files alone with --no-patch', function () {
    $view = "<html><head></head></html>\n";
    file_put_contents(resource_path('views/app.blade.php'), $view);

    $this->artisan('pwa:install', ['--no-patch' => true])->assertSuccessful();

    expect(file_get_contents(resource_path('views/app.blade.php')))->toBe($view);
});

it('keeps existing files unless forced', function () {
    $this->artisan('pwa:install')->assertSuccessful();
    file_put_contents(resource_path('js/pwa/index.ts'), '// customised');

    $this->artisan('pwa:install')->assertSuccessful();
    expect(file_get_contents(resource_path('js/pwa/index.ts')))->toBe('// customised');

    $this->artisan('pwa:install', ['--force' => true])->assertSuccessful();
    expect(file_get_contents(resource_path('js/pwa/index.ts')))->not->toBe('// customised');
});
