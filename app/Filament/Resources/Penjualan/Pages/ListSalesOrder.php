<?php

namespace App\Filament\Resources\Penjualan\Pages;

use App\Erp\Pages\ListPage;
use App\Filament\Resources\Penjualan\SalesOrderResource;

class ListSalesOrder extends ListPage
{
    protected static string $resource = SalesOrderResource::class;
}
