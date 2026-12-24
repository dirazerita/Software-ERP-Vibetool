<?php

namespace App\Erp;

use App\Exceptions\BizException;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Tombol tindakan dengan penanganan aturan bisnis yang seragam. */
class Act
{
    public static function make(string $name, string $label, string $icon, Closure $do, ?string $done = null, string $color = 'gray', array $form = [], string|bool $confirm = false): Action
    {
        $action = Action::make($name)->label($label)->icon($icon)->color($color)->action(static::guard($do, $done));
        if ($form) {
            $action->schema($form)->modalWidth('lg')->modalSubmitActionLabel($label);
        }
        if ($confirm) {
            $action->requiresConfirmation()->modalHeading($label.'?')->modalDescription(is_string($confirm) ? $confirm : null)->modalSubmitActionLabel($label);
        }

        return $action;
    }

    public static function bulk(string $name, string $label, string $icon, Closure $do, ?string $done = null, array $form = []): BulkAction
    {
        $action = BulkAction::make($name)->label($label)->icon($icon)->action(static::guard($do, $done, true))->deselectRecordsAfterCompletion();

        return $form ? $action->schema($form) : $action->requiresConfirmation();
    }

    /** Kesalahan aturan bisnis menjadi pemberitahuan, bukan halaman galat. */
    protected static function guard(Closure $do, ?string $done, bool $bulk = false): Closure
    {
        return $bulk
            ? fn ($action, $livewire, array $data, $records) => static::run($do, $done, $action, ['records' => $records, 'data' => $data, 'livewire' => $livewire, 'action' => $action])
            : fn ($action, $livewire, array $data, array $arguments, $record = null) => static::run($do, $done, $action, ['arguments' => $arguments, 'record' => $record, 'data' => $data, 'livewire' => $livewire, 'action' => $action]);
    }

    protected static function run(Closure $do, ?string $done, Action $action, array $with): mixed
    {
        try {
            $result = app()->call($do, $with);
        } catch (BizException $e) {
            Notification::make()->title($e->getMessage())->danger()->persistent()->send();
            $action->halt();

            return null;
        }
        // Tampilan memakai data terbaru, bukan salinan sebelum tindakan.
        $shown = $with['livewire']->record ?? null;
        if ($shown instanceof Model && $shown->exists && ($fresh = $shown->fresh())) {
            $shown->setRawAttributes($fresh->getAttributes(), true)->setRelations([]);
        }
        $message = is_string($result) ? $result : $done;
        $message && Notification::make()->title($message)->success()->send();

        return is_string($result) ? null : $result;
    }

    public static function try(Closure $do): bool
    {
        try {
            $do();

            return true;
        } catch (BizException $e) {
            Notification::make()->title($e->getMessage())->danger()->persistent()->send();
        } catch (UniqueConstraintViolationException) {
            Notification::make()->title('Data yang sama sudah ada.')->danger()->send();
        } catch (HttpException $e) {
            Notification::make()->title($e->getMessage() ?: 'Tidak diizinkan.')->danger()->send();
        }

        return false;
    }
}
