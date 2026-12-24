<?php

namespace App\Support;

use chillerlan\QRCode\Output\QRMarkupSVG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

/** Kode QR sebagai SVG, tanpa layanan luar. */
class Qr
{
    public static function svg(string $text): string
    {
        return (new QRCode(new QROptions(['outputInterface' => QRMarkupSVG::class, 'outputBase64' => false, 'svgAddXmlHeader' => false, 'addQuietzone' => true, 'quietzoneSize' => 2, 'drawLightModules' => false])))->render($text);
    }
}
