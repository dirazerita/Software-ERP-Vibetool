<?php

namespace App\Erp\Pages;

use App\Erp\Act;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Contracts\Support\Htmlable;

abstract class EditPage extends EditRecord
{
    public function getTitle(): string|Htmlable
    {
        return 'Ubah '.$this->record->label();
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return static::getResource()::filling($data);
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return static::getResource()::saving($data);
    }

    protected function afterSave(): void
    {
        Act::try(fn () => static::getResource()::saved($this->record->refresh())) || throw (new Halt)->rollBackDatabaseTransaction();
    }

    protected function getRedirectUrl(): string
    {
        $r = static::getResource();

        return isset($r::getPages()['view']) ? $r::getUrl('view', ['record' => $this->record]) : $r::getUrl('index');
    }
}
