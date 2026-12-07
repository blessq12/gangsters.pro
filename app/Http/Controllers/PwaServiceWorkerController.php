<?php

namespace App\Http\Controllers;

use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Раздача SW с Service-Worker-Allowed (scope шире каталога скрипта).
 */
final class PwaServiceWorkerController extends Controller
{
    public function publicApp(): BinaryFileResponse
    {
        return $this->serve(
            publicPath: public_path('pwa/public/sw.js'),
            sourceFallback: base_path('apps/public/pwa/sw.js'),
            allowedScope: '/',
        );
    }

    public function backoffice(): BinaryFileResponse
    {
        return $this->serve(
            publicPath: public_path('pwa/backoffice/sw.js'),
            sourceFallback: base_path('apps/backoffice/pwa/sw.js'),
            allowedScope: '/backoffice',
        );
    }

    private function serve(string $publicPath, string $sourceFallback, string $allowedScope): BinaryFileResponse
    {
        $path = is_file($publicPath) ? $publicPath : $sourceFallback;
        abort_unless(is_file($path), 404);

        return response()->file($path, [
            'Content-Type' => 'application/javascript; charset=utf-8',
            'Service-Worker-Allowed' => $allowedScope,
            'Cache-Control' => 'no-cache',
        ]);
    }
}
