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
