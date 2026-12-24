<?php

namespace App\Filament\Pages\Layanan;

use App\Erp\ReportPage;
use App\Models\Vehicle;
use App\Models\VehicleLog;

class BiayaArmada extends ReportPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-truck';

    protected static ?string $slug = 'biaya-armada';

    public static ?string $module = 'layanan';

    public static ?string $cluster_ = 'Laporan';

    public static int $order = 71;

    public static string $label = 'Biaya armada';

    public function tables(): array
    {
        $out = Vehicle::orderBy('plate')->get()->map(function ($v) {
            $logs = VehicleLog::where('vehicle_id', $v->id)->whereBetween('date', [$this->dari, $this->sampai])->get();
            $fuel = $logs->where('kind', 'bbm');
            $km = $logs->whereNotNull('odometer')->max('odometer') - $logs->whereNotNull('odometer')->min('odometer');

            return static::row([$v->plate.' '.$v->name, $fuel->sum('liters'), $fuel->sum('cost'), $logs->where('kind', 'servis')->sum('cost'), $logs->whereNotIn('kind', ['bbm', 'servis'])->sum('cost'), $logs->sum('cost'), $km ?: '', $fuel->sum('liters') > 0 && $km > 0 ? round($km / $fuel->sum('liters'), 1) : '', $km > 0 ? round($logs->sum('cost') / $km) : '']);
        })->all();

        return [['judul' => 'Biaya per kendaraan', 'kolom' => ['Kendaraan', 'Liter', 'BBM', 'Servis', 'Lainnya', 'Total', 'Km', 'Km/liter', 'Rp/km'], 'kanan' => [false, true, true, true, true, true, true, true, true], 'baris' => $out]];
    }
}
