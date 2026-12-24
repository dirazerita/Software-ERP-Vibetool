<?php

namespace App\Filament\Pages\Manufaktur;

use App\Erp\Act;
use App\Erp\ErpPage;
use App\Models\WorkCenter;
use App\Services\ApsService;
use App\Support\Perm;
use Filament\Notifications\Notification;

class JadwalOtomatis extends ErpPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';

    protected static ?string $slug = 'jadwal-otomatis';

    public static ?string $module = 'manufaktur';

    public static ?string $cluster_ = 'Produksi';

    public static int $order = 23;

    public static string $label = 'Jadwal otomatis';

    protected string $view = 'erp.jadwal';

    #[Url]
    public string $aturan = 'terbaik';

    /** Percobaan jam kerja dan jumlah mesin; tidak mengubah data. */
    public array $coba = [];

    public function kembalikan(): void
    {
        $this->coba = [];
    }

    public function terapkan(): void
    {
        Perm::authorize('manufaktur', 'proses');
        Act::try(function () {
            $n = ApsService::apply(isset(ApsService::RULES[$this->aturan]) ? $this->aturan : 'terbaik');
            Notification::make()->title("Jadwal $n perintah produksi disimpan.")->success()->send();
        });
    }

    protected function getViewData(): array
    {
        $rule = isset(ApsService::RULES[$this->aturan]) ? $this->aturan : 'terbaik';
        $try = array_filter($this->coba, fn ($c) => is_array($c) && array_filter($c, fn ($v) => $v !== '' && $v !== null));
        $base = (new ApsService)->plan($rule);

        return ['pusat' => WorkCenter::orderBy('code')->get(), 'dasar' => $base, 'rencana' => $try ? (new ApsService(null, $try))->plan($rule) : $base, 'mencoba' => (bool) $try];
    }
}
