<?php

namespace App\Filament\Resources\Penjualan\Pages;

use App\Erp\Pages\DocumentView;
use App\Filament\Resources\Penjualan\SalesOrderResource;

class ViewSalesOrder extends DocumentView
{
    protected static string $resource = SalesOrderResource::class;
}
