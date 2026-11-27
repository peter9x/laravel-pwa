<?php

it('fails on a fresh application', function () {
    $this->artisan('pwa:doctor')->assertFailed();
});

it('passes once everything is installed', function () {
    config()->set('app.url', 'https://acme.test');
    file_put_contents(resource_path('views/app.blade.php'), "<html>\n<head>\n</head>\n</html>\n");
    file_put_contents(resource_path('js/app.tsx'), "console.log('app');\n");

    $this->artisan('pwa:install')->assertSuccessful();
    $this->artisan('pwa:doctor')->assertSuccessful();
});

it('fails when an icon has the wrong size', function () {
    config()->set('app.url', 'https://acme.test');
    file_put_contents(resource_path('views/app.blade.php'), "<html>\n<head>\n</head>\n</html>\n");
    file_put_contents(resource_path('js/app.tsx'), "console.log('app');\n");
    $this->artisan('pwa:install')->assertSuccessful();

    copy(public_path('pwa/icon-192.png'), public_path('pwa/icon-512.png'));

    $this->artisan('pwa:doctor')->assertFailed();
});

it('checks the configured paths', function () {
    config()->set('app.url', 'https://acme.test');
    config()->set('pwa.install', [
        'root_view' => 'resources/views/admin/app.blade.php',
        'entry' => 'resources/js/admin/app.tsx',
        'js_path' => 'resources/js/admin/pwa',
    ]);

    @mkdir(resource_path('views/admin'), recursive: true);
    @mkdir(resource_path('js/admin'), recursive: true);
    file_put_contents(resource_path('views/admin/app.blade.php'), "<html>\n<head>\n</head>\n</html>\n");
    file_put_contents(resource_path('js/admin/app.tsx'), "console.log('admin');\n");

    $this->artisan('pwa:install')->assertSuccessful();
    $this->artisan('pwa:doctor')->assertSuccessful();

    config()->set('pwa.install.js_path', 'resources/js/missing');
    $this->artisan('pwa:doctor')->assertFailed();
});
