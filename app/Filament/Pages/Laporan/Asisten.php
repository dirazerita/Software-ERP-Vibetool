<?php

namespace App\Filament\Pages\Laporan;

use App\Erp\ErpPage;
use App\Exceptions\BizException;
use App\Services\AssistantService;

class Asisten extends ErpPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-sparkles';

    protected static ?string $slug = 'asisten';

    public static ?string $module = 'laporan';

    public static ?string $cluster_ = 'Analitik';

    public static int $order = 20;

    public static string $label = 'Asisten data (AI)';

    protected string $view = 'erp.asisten';

    public string $tanya = '';

    public array $obrolan = [];

    public function kirim(): void
    {
        $q = trim($this->tanya);
        if ($q === '') {
            return;
        }
        $this->tanya = '';
        $this->obrolan[] = ['dari' => 'saya', 'teks' => mb_substr($q, 0, 1000)];
        try {
            $this->obrolan[] = ['dari' => 'ai', 'teks' => AssistantService::ask($this->obrolan)];
        } catch (BizException $e) {
            $this->obrolan[] = ['dari' => 'galat', 'teks' => $e->getMessage()];
        }
        $this->obrolan = array_slice($this->obrolan, -20);
    }

    public function contoh(string $q): void
    {
        $this->tanya = $q;
        $this->kirim();
    }

    protected function getViewData(): array
    {
        return ['siap' => AssistantService::enabled()];
    }
}
