<?php

namespace App\Filament\Resources\Penjualan\Pages;

use App\Erp\Pages\DocumentView;
use App\Filament\Resources\Penjualan\InvoiceResource;

class ViewInvoice extends DocumentView
{
    protected static string $resource = InvoiceResource::class;
}
