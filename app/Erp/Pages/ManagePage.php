<?php

namespace App\Erp\Pages;

use App\Erp\Act;
use App\Erp\Exporter;
use App\Erp\Importer;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

/** Daftar dengan formulir di panel samping. */
abstract class ManagePage extends ManageRecords
{
    protected function getHeaderActions(): array
    {
        $r = static::getResource();

        return array_values(array_filter([
            ...$this->extraActions(),
            Exporter::action($r),
            $r::$importable ? Importer::action($r) : null,
            $r::canCreate() ? CreateAction::make()->label('Tambah')->icon('heroicon-m-plus')->slideOver()->createAnother(true)
                ->using(function (array $data, CreateAction $action) use ($r) {
                    $record = null;
                    Act::try(function () use (&$record, $data, $r) {
                        $record = $r::store($r::creating($r::saving($data)));
                    }) || $action->halt();

                    return $record;
                })->after(fn ($record) => $r::saved($record)) : null,
        ]));
    }

    protected function extraActions(): array
    {
        $r = static::getResource();

        return $r::headerActions();
    }
}
