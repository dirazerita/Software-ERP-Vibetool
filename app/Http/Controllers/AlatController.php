<?php

namespace App\Http\Controllers;

use App\Services\IotService;
use App\Support\Tenant;
use Illuminate\Http\Request;

/** Pintu masuk data mesin, sensor, pembaca RFID, dan timbangan. */
class AlatController extends Controller
{
    public function __invoke(Request $request)
    {
        $device = IotService::device((string) $request->bearerToken());
        if (! $device?->company) {
            return response()->json(['pesan' => 'Kunci alat tidak dikenal.'], 401);
        }
        Tenant::set($device->company);

        return response()->json(IotService::ingest($device, $request->only('data', 'epc', 'berat', 'stabil', 'satuan', 'baris')));
    }
}
