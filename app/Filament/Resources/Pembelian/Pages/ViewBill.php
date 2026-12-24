<?php

namespace App\Filament\Resources\Pembelian\Pages;

use App\Erp\Pages\DocumentView;
use App\Filament\Resources\Pembelian\BillResource;

class ViewBill extends DocumentView
{
    protected static string $resource = BillResource::class;
}
