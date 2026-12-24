<?php

namespace App\Http\Controllers;

use App\Models\AttendanceDevice;
use App\Services\DeviceService;
use App\Support\Tenant;
use Illuminate\Http\Request;

/** Penerima data mesin absensi yang memakai mode ADMS (ZKTeco, Solution, Fingerspot, dan sejenisnya). */
class MesinAbsenController extends Controller
{
    /** Hanya mesin yang nomor serinya sudah didaftarkan yang dilayani. */
    protected function device(Request $request): AttendanceDevice
    {
        $d = AttendanceDevice::withoutGlobalScopes()->with('company')->where('serial', (string) $request->query('SN'))->where('is_active', true)->first();
        abort_unless($d && $d->company?->is_active, 403, 'Mesin belum terdaftar.');
        Tenant::set($d->company);
        AttendanceDevice::withoutEvents(fn () => $d->update(['last_seen_at' => now(), 'last_ip' => $request->ip()]));

        return $d;
    }

    protected function text(string $body)
    {
        return response($body, 200, ['Content-Type' => 'text/plain']);
    }

    public function salam(Request $request)
    {
        $d = $this->device($request);

        return $this->text(implode("\r\n", ['GET OPTION FROM: '.$d->serial, 'ATTLOGStamp=None', 'OPERLOGStamp=9999', 'ATTPHOTOStamp=None', 'ErrorDelay=30', 'Delay=10', 'TransTimes=00:00;14:05', 'TransInterval=1', 'TransFlag=TransData AttLog', 'TimeZone='.$d->utc_offset, 'Realtime=1', 'Encrypt=None'])."\r\n");
    }

    public function terima(Request $request)
    {
        $d = $this->device($request);

        return $this->text('OK: '.(strtoupper((string) $request->query('table')) === 'ATTLOG' ? DeviceService::store($request->getContent(), $d)['dibaca'] : 0));
    }

    public function perintah(Request $request)
    {
        $this->device($request);

        return $this->text('OK');
    }
}
