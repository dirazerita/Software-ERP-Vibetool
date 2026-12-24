<?php

use App\Http\Controllers\AlatController;
use App\Http\Controllers\ApiController;
use App\Http\Controllers\PonselController;
use App\Http\Middleware\ApiAuth;
use Illuminate\Support\Facades\Route;

Route::post('v1/ponsel/masuk', [PonselController::class, 'masuk'])->middleware('throttle:20,1,ponsel-masuk');
Route::prefix('v1/ponsel')->middleware(['throttle:300,1,ponsel', ApiAuth::class])->controller(PonselController::class)->group(function () {
    Route::get('beranda', 'beranda');
    Route::post('pindah', 'pindah');
    Route::post('keluar', 'keluar');
    Route::get('persetujuan', 'persetujuan');
    Route::post('persetujuan/{id}', 'putuskan')->whereNumber('id');
    Route::get('absen', 'absen');
    Route::post('absen', 'catatAbsen');
    Route::post('cuti', 'cuti');
    Route::get('stok', 'stok');
    Route::get('kasir', 'kasir');
    Route::get('kasir/katalog', 'katalog');
    Route::post('kasir/buka', 'buka');
    Route::post('kasir/tutup', 'tutup');
    Route::post('kasir/hitung', 'hitung');
    Route::post('kasir/jual', 'jual');
});

Route::post('alat', AlatController::class)->middleware('throttle:alat');

Route::prefix('v1')->middleware(['throttle:120,1,api', ApiAuth::class])->controller(ApiController::class)->group(function () {
    Route::get('stok', 'stock');
    Route::post('bayar', 'pay');
    Route::get('dokumen/{type}', 'documents');
    Route::get('dokumen/{type}/{id}', 'document')->whereNumber('id');
    Route::post('dokumen/{type}', 'createDocument');
    Route::get('aplikasi', 'studioList');
    Route::get('aplikasi/{slug}', 'studioIndex');
    Route::get('aplikasi/{slug}/{id}', 'studioShow')->whereNumber('id');
    Route::post('aplikasi/{slug}', 'studioSave');
    Route::put('aplikasi/{slug}/{id}', 'studioSave')->whereNumber('id');
    Route::get('{name}', 'index');
    Route::get('{name}/{id}', 'show')->whereNumber('id');
    Route::post('{name}', 'store');
    Route::put('{name}/{id}', 'update')->whereNumber('id');
});
