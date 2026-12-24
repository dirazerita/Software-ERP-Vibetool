<?php

namespace App\Filament\Resources\Akuntansi\Pages;

use App\Erp\Pages\ListPage;
use App\Filament\Resources\Akuntansi\CashTransactionResource;

class ListCashTransaction extends ListPage
{
    protected static string $resource = CashTransactionResource::class;
}
