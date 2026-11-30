<?php

namespace Peter9x\LaravelPwa\Http\Controllers;

use Illuminate\Http\Request;
use Peter9x\LaravelPwa\Pwa;
use Symfony\Component\HttpFoundation\Response;

class ServiceWorkerController
{
    use ResolvesApp;

    public function __invoke(Request $request, Pwa $pwa): Response
    {
        $app = $this->pwaApp($request, $pwa);
        $serviceWorker = $app->serviceWorker();

        $script = $pwa->enabled()
            ? $serviceWorker->render()
            : $serviceWorker->killSwitch();

        $response = response($script, 200, [
            'Content-Type' => 'application/javascript; charset=utf-8',
            // The worker script must always be revalidated, otherwise updates are delayed.
            'Cache-Control' => 'no-cache',
            'Service-Worker-Allowed' => $app->scope(),
            'X-Content-Type-Options' => 'nosniff',
        ]);

        $response->setEtag(sha1($script));
        $response->isNotModified($request);

        return $response;
    }
}
