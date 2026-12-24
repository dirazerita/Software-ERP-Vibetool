<?php

namespace App\Models\Concerns;

use App\Services\AutomationService;

trait FiresAutomation
{
    protected static function bootFiresAutomation(): void
    {
        static::created(fn ($m) => AutomationService::fire($m, 'dibuat'));
        static::updated(fn ($m) => AutomationService::fire($m, 'diubah'));
    }
}
