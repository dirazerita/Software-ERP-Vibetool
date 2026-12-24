<?php

namespace App\Filament\Resources\Manufaktur\Pages;

use App\Erp\Pages\CreatePage;
use App\Filament\Resources\Manufaktur\ProductionOrderResource;

class CreateProductionOrder extends CreatePage
{
    protected static string $resource = ProductionOrderResource::class;
}
