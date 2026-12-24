<?php

use App\Http\Controllers\MesinAbsenController;
use Illuminate\Support\Facades\Route;

Route::prefix('iclock')->middleware('throttle:600,1,mesin')->controller(MesinAbsenController::class)->group(function () {
    Route::get('cdata', 'salam');
    Route::post('cdata', 'terima');
    Route::get('getrequest', 'perintah');
    Route::post('devicecmd', 'perintah');
});
