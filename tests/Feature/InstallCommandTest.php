<?php

it('publishes the config and the default icons, not the frontend helpers', function () {
    $this->artisan('pwa:install')->assertSuccessful();

    expect(config_path('pwa.php'))->toBeFile()
        ->and(public_path('pwa/icon-512.png'))->toBeFile()
        ->and(public_path('pwa/icon-maskable-512.png'))->toBeFile()
        ->and(resource_path('js/pwa'))->not->toBeDirectory();
});

it('patches the root view and the entry point', function () {
    file_put_contents(resource_path('views/app.blade.php'), "<html>\n    <head>\n        @inertiaHead\n    </head>\n</html>\n");
    file_put_contents(resource_path('js/app.tsx'), "import { createRoot } from 'react-dom/client';\n\ncreateRoot(el);\n");

    $this->artisan('pwa:install')->assertSuccessful();
    // Running it twice must not duplicate anything.
    $this->artisan('pwa:install')->assertSuccessful();

    $view = file_get_contents(resource_path('views/app.blade.php'));
    $entry = file_get_contents(resource_path('js/app.tsx'));

    expect($view)->toContain("        @inertiaHead\n        @pwaHead\n    </head>")
        ->and(substr_count($view, '@pwaHead'))->toBe(1)
        ->and($entry)->toStartWith("import { registerPwa } from '@laravel-pwa';\n")
        ->and($entry)->toEndWith("\nregisterPwa();\n")
        ->and(substr_count($entry, 'registerPwa();'))->toBe(1)
        ->and($entry)->not->toContain('inertia');
});

it('adds the inertia integration only when the project uses inertia', function () {
    $this->scaffoldProject();
    file_put_contents(base_path('package.json'), json_encode(['dependencies' => ['@inertiajs/react' => '^2.0.0']]));

    $this->artisan('pwa:install')->assertSuccessful();

    expect(file_get_contents(resource_path('js/app.tsx')))
        ->toStartWith("import { registerPwa } from '@laravel-pwa';\nimport { registerInertiaOffline } from '@laravel-pwa/inertia';\n")
        ->toEndWith("\nregisterPwa();\nregisterInertiaOffline();\n");
});

it('adds the alias to the vite config', function (string $config, string $expected) {
    file_put_contents(base_path('vite.config.ts'), $config);

    $this->artisan('pwa:install')->assertSuccessful();
    $this->artisan('pwa:install')->assertSuccessful();

    $patched = file_get_contents(base_path('vite.config.ts'));

    expect($patched)->toContain($expected)
        ->and(substr_count($patched, '@laravel-pwa'))->toBe(1);
})->with([
    'no resolve' => [
        "export default defineConfig({\n    plugins: [],\n});\n",
        "defineConfig({\n    resolve: {\n        alias: {\n            '@laravel-pwa': '/vendor/peter9x/laravel-pwa/resources/js',\n        },\n    },\n    plugins: [],",
    ],
    'resolve without alias' => [
        "export default defineConfig({\n    resolve: {\n        dedupe: ['react'],\n    },\n});\n",
        "resolve: {\n        alias: {\n            '@laravel-pwa': '/vendor/peter9x/laravel-pwa/resources/js',\n        },\n        dedupe: ['react'],",
    ],
    'existing aliases' => [
        "export default defineConfig({\n    resolve: {\n        alias: {\n            '@': '/resources/js',\n        },\n    },\n});\n",
        "alias: {\n            '@laravel-pwa': '/vendor/peter9x/laravel-pwa/resources/js',\n            '@': '/resources/js',",
    ],
]);

it('adds the paths to tsconfig.json and the source to tailwind', function () {
    $this->scaffoldProject();
    mkdir(resource_path('css'));
    file_put_contents(base_path('tsconfig.json'), "{\n    // comments are allowed here\n    \"compilerOptions\": {\n        \"paths\": {\n            \"@/*\": [\"./resources/js/*\"]\n        }\n    }\n}\n");
    file_put_contents(resource_path('css/app.css'), "@import 'tailwindcss';\n\n@theme {}\n");

    $this->artisan('pwa:install')->assertSuccessful();
    $this->artisan('pwa:install')->assertSuccessful();

    $tsconfig = file_get_contents(base_path('tsconfig.json'));
    $css = file_get_contents(resource_path('css/app.css'));

    expect($tsconfig)
        ->toContain("\"paths\": {\n            \"@laravel-pwa\": [\"./vendor/peter9x/laravel-pwa/resources/js/index.ts\"],\n            \"@laravel-pwa/*\": [\"./vendor/peter9x/laravel-pwa/resources/js/*\"],\n            \"@/*\"")
        ->and(substr_count($tsconfig, '"@laravel-pwa"'))->toBe(1)
        ->and($css)->toStartWith("@import 'tailwindcss';\n@source '../../vendor/peter9x/laravel-pwa/resources/js';\n")
        ->and(substr_count($css, '@source'))->toBe(1);
});

it('leaves application files alone with --no-patch', function () {
    $this->scaffoldProject();
    $view = file_get_contents(resource_path('views/app.blade.php'));
    $vite = file_get_contents(base_path('vite.config.js'));

    $this->artisan('pwa:install', ['--no-patch' => true])->assertSuccessful();

    expect(file_get_contents(resource_path('views/app.blade.php')))->toBe($view)
        ->and(file_get_contents(base_path('vite.config.js')))->toBe($vite);
});

it('copies the helpers into the project with --publish', function () {
    $this->scaffoldProject();

    $this->artisan('pwa:install', ['--publish' => true])->assertSuccessful();

    expect(resource_path('js/pwa/index.ts'))->toBeFile()
        ->and(resource_path('js/pwa/register.ts'))->toBeFile()
        ->and(resource_path('js/pwa/inertia.ts'))->toBeFile()
        ->and(resource_path('js/pwa/hooks/usePwaInstall.ts'))->toBeFile()
        ->and(resource_path('js/pwa/components/InstallPrompt.tsx'))->toBeFile()
        ->and(file_get_contents(resource_path('js/app.tsx')))->toStartWith("import { registerPwa } from './pwa';\n")
        ->and(file_get_contents(base_path('vite.config.js')))->not->toContain('@laravel-pwa');
});

it('keeps existing files unless forced', function () {
    $this->artisan('pwa:install', ['--publish' => true])->assertSuccessful();
    file_put_contents(resource_path('js/pwa/index.ts'), '// customised');

    $this->artisan('pwa:install', ['--publish' => true])->assertSuccessful();
    expect(file_get_contents(resource_path('js/pwa/index.ts')))->toBe('// customised');

    $this->artisan('pwa:install', ['--publish' => true, '--force' => true])->assertSuccessful();
    expect(file_get_contents(resource_path('js/pwa/index.ts')))->not->toBe('// customised');
});

it('uses the configured paths for a separate admin app', function () {
    config()->set('pwa.install', [
        'root_view' => 'resources/views/admin/app.blade.php',
        'entry' => 'resources/js/admin/app.tsx',
        'js_path' => 'resources/js/admin/pwa',
    ]);

    $this->scaffoldProject('resources/views/admin/app.blade.php', 'resources/js/admin/app.tsx');

    $this->artisan('pwa:install', ['--publish' => true])->assertSuccessful();

    expect(resource_path('js/admin/pwa/register.ts'))->toBeFile()
        ->and(resource_path('js/pwa'))->not->toBeDirectory()
        ->and(file_get_contents(resource_path('views/admin/app.blade.php')))->toContain('@pwaHead')
        ->and(file_get_contents(resource_path('js/admin/app.tsx')))->toStartWith("import { registerPwa } from './pwa';\n");
});

it('accepts the paths as options', function () {
    $this->scaffoldProject(entry: 'resources/js/admin/app.tsx');

    $this->artisan('pwa:install', [
        '--publish' => true,
        '--entry' => 'resources/js/admin/app.tsx',
        '--js-path' => 'resources/js/shared/pwa',
    ])->assertSuccessful();

    expect(resource_path('js/shared/pwa/index.ts'))->toBeFile()
        ->and(file_get_contents(resource_path('js/admin/app.tsx')))->toStartWith("import { registerPwa } from '../shared/pwa';\n");
});
