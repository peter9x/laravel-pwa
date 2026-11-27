<?php

use Peter9x\LaravelPwa\Support\InstallPaths;

it('builds the import specifier relative to the entry point', function (string $entry, string $jsPath, string $expected) {
    expect((new InstallPaths(entry: $entry, jsPath: $jsPath))->importFromEntry())->toBe($expected);
})->with([
    ['resources/js/app.tsx', 'resources/js/pwa', './pwa'],
    ['resources/js/backend/app.tsx', 'resources/js/backend/pwa', './pwa'],
    ['resources/js/app.tsx', 'resources/js/backend/pwa', './backend/pwa'],
    ['resources/js/backend/app.tsx', 'resources/js/pwa', '../pwa'],
    ['resources/js/admin/app.tsx', 'resources/js/shared/pwa', '../shared/pwa'],
]);

it('falls back to the first existing default entry point', function () {
    file_put_contents(resource_path('js/app.jsx'), '');

    expect((new InstallPaths)->entry())->toBe('resources/js/app.jsx');
});

it('accepts absolute paths inside the project', function () {
    expect((new InstallPaths(rootView: base_path('resources/views/admin.blade.php')))->rootView())
        ->toBe('resources/views/admin.blade.php');
});
