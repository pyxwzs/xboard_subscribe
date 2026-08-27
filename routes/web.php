<?php

use App\Http\Controllers\SubscribeController;
use App\Http\Middleware\ClientToken;
use App\Http\Middleware\MatchSubscribePath;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| subscribe_path comes only from v2_settings.subscribe_path (DB).
|--------------------------------------------------------------------------
*/

Route::get('/', function () {
    return response('OK', 200)->header('Content-Type', 'text/plain');
});

Route::get('/health', function () {
    $path = subscribe_service_path();

    return response()->json([
        'ok' => $path !== '',
        'subscribe_path' => $path !== '' ? $path : null,
    ], $path !== '' ? 200 : 503);
});

Route::get('/{any}', [SubscribeController::class, 'subscribe'])
    ->middleware([MatchSubscribePath::class, ClientToken::class])
    ->where('any', '.+')
    ->name('client.subscribe');
