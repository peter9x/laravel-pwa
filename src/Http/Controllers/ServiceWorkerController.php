<?php

namespace Peter9x\LaravelPwa\Http\Controllers;

use Illuminate\Http\Request;
use Peter9x\LaravelPwa\ServiceWorker\ServiceWorkerBuilder;
use Symfony\Component\HttpFoundation\Response;

class ServiceWorkerController
{
    public function __invoke(Request $request, ServiceWorkerBuilder $serviceWorker): Response
    {
        $script = config('pwa.enabled', true)
            ? $serviceWorker->render()
            : $serviceWorker->killSwitch();

        $response = response($script, 200, [
            'Content-Type' => 'application/javascript; charset=utf-8',
            // The worker script must always be revalidated, otherwise updates are delayed.
            'Cache-Control' => 'no-cache',
            'Service-Worker-Allowed' => (string) config('pwa.service_worker.scope', '/'),
            'X-Content-Type-Options' => 'nosniff',
        ]);

        $response->setEtag(sha1($script));
        $response->isNotModified($request);

        return $response;
    }
}
