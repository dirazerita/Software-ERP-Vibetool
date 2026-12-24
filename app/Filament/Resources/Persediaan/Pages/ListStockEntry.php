<?php

namespace App\Filament\Resources\Persediaan\Pages;

use App\Erp\Pages\ListPage;
use App\Filament\Resources\Persediaan\StockEntryResource;

class ListStockEntry extends ListPage
{
    protected static string $resource = StockEntryResource::class;
}
