<?php

use App\Http\Controllers\ApiController;
use App\Http\Middleware\ApiAuth;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware(['throttle:120,1,api', ApiAuth::class])->controller(ApiController::class)->group(function () {
    Route::get('stok', 'stock');
    Route::post('bayar', 'pay');
    Route::get('dokumen/{type}', 'documents');
    Route::get('dokumen/{type}/{id}', 'document')->whereNumber('id');
    Route::post('dokumen/{type}', 'createDocument');
    Route::get('{name}', 'index');
    Route::get('{name}/{id}', 'show')->whereNumber('id');
    Route::post('{name}', 'store');
    Route::put('{name}/{id}', 'update')->whereNumber('id');
});
