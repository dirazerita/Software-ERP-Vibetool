<?php

namespace App\Filament\Resources\Pembelian\Pages;

use App\Erp\Pages\ListPage;
use App\Filament\Resources\Pembelian\PurchaseOrderResource;

class ListPurchaseOrder extends ListPage
{
    protected static string $resource = PurchaseOrderResource::class;
}
