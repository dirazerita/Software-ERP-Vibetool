<?php

namespace App\Erp\Pages;

use App\Erp\Exporter;
use App\Erp\Importer;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

abstract class ListPage extends ListRecords
{
    protected function getHeaderActions(): array
    {
        $r = static::getResource();

        return array_values(array_filter([
            ...$r::headerActions(),
            Exporter::action($r),
            $r::$importable ? Importer::action($r) : null,
            $r::canCreate() ? CreateAction::make()->label('Tambah')->icon('heroicon-m-plus') : null,
        ]));
    }
}
