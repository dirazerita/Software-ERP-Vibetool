<?php

namespace App\Filament\Resources\Pembelian\Pages;

use App\Erp\Pages\DocumentView;
use App\Filament\Resources\Pembelian\GoodsReceiptResource;

class ViewGoodsReceipt extends DocumentView
{
    protected static string $resource = GoodsReceiptResource::class;
}
