<?php

namespace App\Filament\Resources\Manufaktur\Pages;

use App\Erp\Pages\ListPage;
use App\Filament\Resources\Manufaktur\ProductionOrderResource;

class ListProductionOrder extends ListPage
{
    protected static string $resource = ProductionOrderResource::class;
}
