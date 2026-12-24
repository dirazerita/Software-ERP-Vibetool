<?php

use App\Http\Controllers\BahasaController;
use App\Http\Controllers\BerkasController;
use App\Http\Controllers\CetakController;
use App\Http\Controllers\FormulirController;
use App\Http\Controllers\KotakMasukController;
use App\Http\Controllers\LapanganController;
use App\Http\Controllers\MarketplaceController;
use App\Http\Controllers\PemasokController;
use App\Http\Controllers\PublikController;
use App\Http\Controllers\SsoController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/app');
Route::get('bahasa/{kode}', BahasaController::class)->name('bahasa');
Route::redirect('/login', '/app/login')->name('login');

Route::middleware('throttle:30,1,sso')->controller(SsoController::class)->group(function () {
    Route::get('masuk/saml/metadata', 'samlMetadata')->name('saml.metadata');
    Route::post('masuk/saml/terima', 'saml')->name('saml.terima');
    Route::get('masuk/{penyedia}', 'mulai')->name('sso');
    Route::get('masuk/{penyedia}/kembali', 'kembali')->name('sso.kembali');
});

Route::get('marketplace/{platform}/kembali', [MarketplaceController::class, 'kembali'])->middleware(['auth', 'throttle:30,1,sso'])->name('marketplace.kembali');

Route::middleware('auth')->prefix('cetak')->controller(CetakController::class)->group(function () {
    Route::get('label', 'label')->name('cetak.label');
    Route::get('meja/{id?}', 'meja')->name('cetak.meja');
    Route::get('studio/{id}', 'studio')->whereNumber('id')->name('cetak.studio');
    foreach (['dapur' => 'dapur', 'timbang' => 'timbang', 'kiriman' => 'kiriman', 'dokumen' => 'dokumen', 'struk' => 'struk', 'kuitansi' => 'kuitansi', 'tanda-terima' => 'tandaTerima', 'stok' => 'stok', 'gudang' => 'gudang', 'spk' => 'spk', 'slip' => 'slip', 'slip-semua' => 'slipSemua', 'kontrak' => 'kontrak'] as $path => $method) {
        Route::get($path.'/{id}', $method)->name('cetak.'.$path);
    }
});

Route::middleware('auth')->prefix('berkas')->controller(BerkasController::class)->whereNumber('id')->group(function () {
    Route::get('obrolan/{id}', 'obrolan')->name('berkas.obrolan');
    Route::get('materi/{id}', 'materi')->name('berkas.materi');
    Route::get('absen/{id}/{kapan}', 'absen')->whereIn('kapan', ['masuk', 'pulang'])->name('berkas.absen');
    Route::get('ttd/{id}', 'ttd')->name('berkas.ttd');
    Route::get('faktur-pemasok/{id}', 'fakturPemasok')->name('berkas.faktur-pemasok');
    Route::get('antar/{id}', 'antar')->name('berkas.antar');
    Route::get('kotak-masuk/{id}', 'kotakMasuk')->name('berkas.kotak-masuk');
    Route::get('studio/{id}/{kolom}', 'studio')->whereNumber('id')->name('berkas.studio');
    Route::get('agen/{id}/{ke}', 'agen')->whereNumber('ke')->name('berkas.agen');
});

Route::controller(PublikController::class)->group(function () {
    Route::middleware('throttle:120,1,lihat')->group(function () {
        Route::get('portal/{token}', 'portal')->name('portal');
        Route::get('d/{token}', 'dokumen')->name('dokumen.publik');
        Route::get('d/{token}/pdf', 'unduh')->name('dokumen.unduh');
        Route::get('tiket/{token}', 'tiket')->name('tiket.lihat');
        Route::get('ttd/{token}', 'ttd')->name('ttd');
        Route::get('sertifikat/{token}', 'sertifikat')->name('sertifikat');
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
    Route::post('webhook/bank/{slug}', 'webhookBank')->middleware('throttle:300,1,webhook')->name('webhook.bank');
    Route::match(['get', 'post'], 'webhook/whatsapp/{slug}', [KotakMasukController::class, 'whatsapp'])->middleware('throttle:600,1,webhook')->name('webhook.whatsapp');
    Route::post('webhook/fonnte/{slug}/{kunci}', [KotakMasukController::class, 'fonnte'])->middleware('throttle:600,1,webhook')->name('webhook.fonnte');
    Route::post('webhook/marketplace/{platform}', [KotakMasukController::class, 'marketplace'])->middleware('throttle:600,1,webhook')->name('webhook.marketplace');
    Route::post('webhook/mekari/{token}', 'webhookMekari')->middleware('throttle:300,1,webhook')->name('webhook.mekari');
    Route::post('webhook/bayar/{slug}/{provider}', 'webhook')->middleware('throttle:300,1,webhook')->name('webhook.bayar');
});

Route::controller(FormulirController::class)->prefix('formulir/{token}')->middleware('throttle:20,1,formulir')->group(function () {
    Route::get('/', 'buka')->name('studio.formulir');
    Route::post('/', 'kirim');
});
Route::controller(KotakMasukController::class)->prefix('chat/{slug}')->group(function () {
    Route::get('/', 'situs')->middleware('throttle:60,1,lihat')->name('chat');
    Route::get('pesan', 'pesan')->middleware('throttle:120,1,chat-baca')->name('chat.pesan');
    Route::post('kirim', 'kirim')->middleware('throttle:20,1,chat-kirim')->name('chat.kirim');
});

Route::controller(LapanganController::class)->whereNumber('id')->group(function () {
    Route::middleware('throttle:120,1,lihat')->group(function () {
        Route::get('meja/{token}', 'meja')->name('meja');
        Route::get('antar/{token}', 'antar')->name('antar');
    });
    Route::middleware('throttle:30,1,kirim')->group(function () {
        Route::post('meja/{token}', 'pesanMeja');
        Route::post('meja/{token}/panggil', 'panggil')->name('meja.panggil');
        Route::post('antar/{token}/{id}', 'laporAntar')->name('antar.lapor');
    });
});

Route::prefix('pemasok/{slug}')->controller(PemasokController::class)->whereNumber('id')->group(function () {
    Route::middleware('throttle:120,1,lihat')->group(function () {
        Route::get('/', 'index')->name('pemasok');
        Route::get('daftar', 'daftar')->name('pemasok.daftar');
        Route::get('pesanan/{id}', 'pesanan')->name('pemasok.pesanan');
        Route::get('pesanan/{id}/pdf', 'cetak')->name('pemasok.cetak');
    });
    Route::middleware('throttle:10,1,pemasok')->group(function () {
        Route::post('kode', 'kode')->name('pemasok.kode');
        Route::post('masuk', 'masuk')->name('pemasok.masuk');
        Route::post('keluar', 'keluar')->name('pemasok.keluar');
        Route::post('daftar', 'simpan');
        Route::post('pesanan/{id}/konfirmasi', 'konfirmasi')->name('pemasok.konfirmasi');
        Route::post('pesanan/{id}/faktur', 'faktur')->name('pemasok.faktur');
    });
});
