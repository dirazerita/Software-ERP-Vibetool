<?php

namespace App\Filament\Pages\Pos;

use App\Erp\Act;
use App\Erp\ErpPage;
use App\Models\DiningItem;
use App\Models\KitchenStation;
use App\Services\RestaurantService;
use App\Support\Perm;

class Dapur extends ErpPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-fire';

    protected static ?string $slug = 'dapur';

    public static ?string $module = 'pos';

    public static ?string $cluster_ = 'Restoran';

    public static int $order = 42;

    public static string $label = 'Layar dapur';

    protected string $view = 'erp.dapur';

    #[Url]
    public ?string $bagian = null;

    public function maju(int $id): void
    {
        Perm::authorize('pos', 'buat');
        $i = RestaurantService::item($id);
        Act::try(fn () => RestaurantService::advance($i));
    }

    /** Seluruh pesanan satu meja maju bersama. */
    public function majuSemua(int $pesanan): void
    {
        Perm::authorize('pos', 'buat');
        foreach (DiningItem::where('dining_order_id', $pesanan)->whereHas('diningOrder')->whereIn('status', ['antre', 'dimasak'])->when((int) $this->bagian, fn ($q, $b) => $q->where('kitchen_station_id', $b))->get() as $i) {
            RestaurantService::advance($i);
        }
    }

    protected function getViewData(): array
    {
        $items = DiningItem::with('diningOrder.diningTable', 'kitchenStation')->whereHas('diningOrder', fn ($q) => $q->where('opened_at', '>=', now()->subDay()))->whereIn('status', ['antre', 'dimasak', 'siap'])
            ->when((int) $this->bagian, fn ($q, $b) => $q->where('kitchen_station_id', $b))->orderBy('sent_at')->orderBy('id')->limit(300)->get();

        return ['bagians' => KitchenStation::where('is_active', true)->orderBy('name')->pluck('name', 'id'), 'pesanan' => $items->groupBy('dining_order_id'), 'jumlah' => $items->countBy('status')];
    }
}
