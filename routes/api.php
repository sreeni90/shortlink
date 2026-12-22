<?php

use App\Http\Controllers\Api\V1\LinkController;
use Illuminate\Support\Facades\Route;

// REST API, authenticated with a workspace API key ("Authorization: Bearer slk_…").
// The key decides the workspace; there is no workspace in the path.
Route::prefix('v1')->group(function () {
    Route::middleware('api.key:links:read')->group(function () {
        Route::get('/links', [LinkController::class, 'index'])->name('api.links.index');
        Route::get('/links/{link}', [LinkController::class, 'show'])->whereNumber('link')->name('api.links.show');
    });

    Route::middleware('api.key:links:write')->group(function () {
        Route::post('/links', [LinkController::class, 'store'])->name('api.links.store');
        Route::delete('/links/{link}', [LinkController::class, 'destroy'])->whereNumber('link')->name('api.links.destroy');
    });
});
