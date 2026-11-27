<?php

namespace Peter9x\LaravelPwa\Http\Controllers;

use Illuminate\Http\Request;
use Peter9x\LaravelPwa\Manifest\ManifestBuilder;
use Symfony\Component\HttpFoundation\Response;

class ManifestController
{
    public function __invoke(Request $request, ManifestBuilder $manifest): Response
    {
        abort_unless(config('pwa.enabled', true), 404);

        $response = response($manifest->toJson(), 200, [
            'Content-Type' => 'application/manifest+json; charset=utf-8',
            'Cache-Control' => 'no-cache',
        ]);

        $response->setEtag(sha1((string) $response->getContent()));
        $response->isNotModified($request);

        return $response;
    }
}
