<?php

use App\Http\Controllers\CetakController;
use App\Http\Controllers\PublikController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/app');
Route::redirect('/login', '/app/login')->name('login');

Route::middleware('auth')->prefix('cetak')->controller(CetakController::class)->group(function () {
    Route::get('label', 'label')->name('cetak.label');
    foreach (['dokumen' => 'dokumen', 'struk' => 'struk', 'kuitansi' => 'kuitansi', 'tanda-terima' => 'tandaTerima', 'stok' => 'stok', 'gudang' => 'gudang', 'spk' => 'spk', 'slip' => 'slip'] as $path => $method) {
        Route::get($path.'/{id}', $method)->name('cetak.'.$path);
    }
});

Route::controller(PublikController::class)->group(function () {
    Route::middleware('throttle:120,1,lihat')->group(function () {
        Route::get('portal/{token}', 'portal')->name('portal');
        Route::get('d/{token}', 'dokumen')->name('dokumen.publik');
        Route::get('d/{token}/pdf', 'unduh')->name('dokumen.unduh');
        Route::get('tiket/{token}', 'tiket')->name('tiket.lihat');
        Route::get('ttd/{token}', 'ttd')->name('ttd');
        Route::get('penawaran/{token}', 'vendor')->name('vendor.penawaran');
        Route::get('bantuan/{slug}', 'bantuan')->name('bantuan');
        Route::get('bantuan/{slug}/{artikel}', 'artikel')->name('artikel');
        Route::get('karier/{slug}/{job?}', 'karier')->name('karier');
        Route::get('toko/{slug}', 'toko')->name('toko');
        Route::get('toko/{slug}/keranjang', 'keranjang')->name('toko.keranjang');
        Route::post('toko/{slug}/isi', 'isiKeranjang')->name('toko.isi');
    });
    Route::middleware('throttle:15,1,kirim')->group(function () {
        Route::post('portal/{token}', 'portalTiket');
        Route::post('d/{token}/jawab', 'jawab')->name('dokumen.jawab');
        Route::post('d/{token}/bayar', 'bayar')->name('dokumen.bayar');
        Route::post('tiket/{token}', 'balasTiket');
        Route::post('ttd/{token}', 'tandaTangan');
        Route::post('penawaran/{token}', 'kirimPenawaran');
        Route::post('bantuan/{slug}', 'kirimTiket');
        Route::post('karier/{slug}/{job}', 'lamar');
        Route::post('toko/{slug}/pesan', 'pesan')->name('toko.pesan');
    });
    Route::post('webhook/bayar/{slug}/{provider}', 'webhook')->middleware('throttle:300,1,webhook')->name('webhook.bayar');
});
