<?php

namespace App\Filament\Resources\Crm\Pages;

use App\Erp\Pages\ManagePage;
use App\Filament\Resources\Crm\OutboxMessageResource;

class ManageOutboxMessage extends ManagePage
{
    protected static string $resource = OutboxMessageResource::class;
}
