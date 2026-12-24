<?php

namespace App\Filament\Resources\Pembelian\Pages;

use App\Erp\Pages\DocumentView;
use App\Filament\Resources\Pembelian\PurchaseOrderResource;

class ViewPurchaseOrder extends DocumentView
{
    protected static string $resource = PurchaseOrderResource::class;
}
