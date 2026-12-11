<?php

use App\Http\Controllers\Console\BridgeController;
use Illuminate\Support\Facades\Route;

// The developer console bridge's calls into Laravel (#834): `/console/internal/*`, registered in bootstrap/app.php
// outside the web middleware (no portal session, no CSRF) behind `VerifyConsoleBridge`. The image's nginx serves these
// paths to 127.0.0.1 only. The ids are console session ids, looked up in the controller.
Route::post('/claim', [BridgeController::class, 'claim'])->name('console.internal.claim');
Route::post('/sessions/{session}/line', [BridgeController::class, 'line'])->whereNumber('session')->name('console.internal.line');
Route::post('/sessions/{session}/alive', [BridgeController::class, 'alive'])->whereNumber('session')->name('console.internal.alive');
Route::post('/sessions/{session}/close', [BridgeController::class, 'close'])->whereNumber('session')->name('console.internal.close');
