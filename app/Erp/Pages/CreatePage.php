<?php

namespace App\Erp\Pages;

use App\Erp\Act;
use Filament\Support\Exceptions\Halt;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

abstract class CreatePage extends CreateRecord
{
    protected static bool $canCreateAnother = false;

    protected function handleRecordCreation(array $data): Model
    {
        $r = static::getResource();
        $record = null;
        Act::try(function () use (&$record, $data, $r) {
            $record = $r::store($r::creating($r::saving($data)));
        }) || throw (new Halt)->rollBackDatabaseTransaction();

        return $record;
    }

    protected function afterCreate(): void
    {
        Act::try(fn () => static::getResource()::saved($this->record->refresh())) || throw (new Halt)->rollBackDatabaseTransaction();
    }

    protected function getRedirectUrl(): string
    {
        $r = static::getResource();

        return isset($r::getPages()['view']) ? $r::getUrl('view', ['record' => $this->record]) : $r::getUrl('index');
    }
}
