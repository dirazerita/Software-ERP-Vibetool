<?php

namespace App\Support;

use App\Exceptions\BizException;
use Illuminate\Support\Facades\Storage;

/** Menyimpan foto dari kamera (data URL JPEG) ke penyimpanan pribadi. */
class Photo
{
    public static function store(?string $data, string $folder): ?string
    {
        if (! $data) {
            return null;
        }
        if (strlen($data) > 3_000_000 || ! preg_match('#^data:image/jpeg;base64,([A-Za-z0-9+/=]+)$#', $data, $m)) {
            throw new BizException('Foto tidak terbaca. Coba ambil ulang.');
        }
        $bytes = base64_decode($m[1], true);
        $info = $bytes ? @getimagesizefromstring($bytes) : false;
        if (! $info || $info[2] !== IMAGETYPE_JPEG || $info[0] > 4000 || $info[1] > 4000) {
            throw new BizException('Foto tidak terbaca. Coba ambil ulang.');
        }
        $path = $folder.'/'.Tenant::id().'/'.now()->format('Y/m').'/'.bin2hex(random_bytes(16)).'.jpg';
        Storage::disk('local')->put($path, $bytes);

        return $path;
    }
}
