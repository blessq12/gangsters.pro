<?php

use App\Http\Controllers\PwaServiceWorkerController;
use Illuminate\Support\Facades\Route;

/*
| PWA SW: явные маршруты + Service-Worker-Allowed (см. public/.htaccess rewrite
| и ops/nginx/pwa-service-worker-allowed.conf для nginx).
*/
Route::get('/pwa/public/sw.js', [PwaServiceWorkerController::class, 'publicApp']);
Route::get('/pwa/backoffice/sw.js', [PwaServiceWorkerController::class, 'backoffice']);

Route::get('/images/og/{asset}', function (string $asset) {
    $safeName = basename($asset);
    if ($safeName !== $asset) {
        abort(404);
    }

    $path = public_path('images/og/'.$safeName);
    if (! is_file($path)) {
        abort(404);
    }

    return response()->file($path);
})->where('asset', '[a-zA-Z0-9\-\.]+');

Route::get('/favicon/{asset}', function (string $asset) {
    $safeName = basename($asset);
    if ($safeName !== $asset) {
        abort(404);
    }

    $path = public_path('favicon/'.$safeName);
    if (! is_file($path)) {
        abort(404);
    }

    return response()->file($path);
})->where('asset', '[a-zA-Z0-9\-\.]+');

Route::get('/backoffice/{any?}', static function () {
    abort_unless((bool) config('backoffice.enabled'), 404);

    // HTML shell нельзя кешировать: hashed chunk URLs должны обновляться после каждой сборки.
    return response()
        ->view('backoffice')
        ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
        ->header('Pragma', 'no-cache')
        ->header('Expires', '0');
})->where('any', '.*');

Route::view('/{any?}', 'app')->where('any', '.*');
