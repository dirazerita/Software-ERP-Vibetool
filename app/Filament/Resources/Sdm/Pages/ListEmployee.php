<?php

namespace App\Filament\Resources\Sdm\Pages;

use App\Erp\Pages\ListPage;
use App\Filament\Resources\Sdm\EmployeeResource;

class ListEmployee extends ListPage
{
    protected static string $resource = EmployeeResource::class;
}
