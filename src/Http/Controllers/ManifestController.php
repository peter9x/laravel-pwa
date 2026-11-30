<?php

namespace Peter9x\LaravelPwa\Http\Controllers;

use Illuminate\Http\Request;
use Peter9x\LaravelPwa\Pwa;
use Symfony\Component\HttpFoundation\Response;

class ManifestController
{
    use ResolvesApp;

    public function __invoke(Request $request, Pwa $pwa): Response
    {
        abort_unless($pwa->enabled(), 404);

        $response = response($this->pwaApp($request, $pwa)->manifest()->toJson(), 200, [
            'Content-Type' => 'application/manifest+json; charset=utf-8',
            'Cache-Control' => 'no-cache',
        ]);

        $response->setEtag(sha1((string) $response->getContent()));
        $response->isNotModified($request);

        return $response;
    }
}
