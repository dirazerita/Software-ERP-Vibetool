<?php

namespace App\Models\Concerns;

use App\Models\AuditLog;

trait Audits
{
    protected static function bootAudits(): void
    {
        static::created(fn ($m) => $m->writeAudit('dibuat', $m->getAttributes()));
        static::updated(function ($m) {
            $changes = [];
            foreach ($m->getChanges() as $key => $new) {
                if ($key === 'updated_at') {
                    continue;
                }
                $changes[$key] = [$m->getRawOriginal($key), $new];
            }
            if ($changes) {
                $m->writeAudit('diubah', $changes);
            }
        });
        static::deleted(fn ($m) => $m->writeAudit('dihapus', $m->getAttributes()));
    }

    public function writeAudit(string $event, array $changes = []): void
    {
        if (! $this->auditEnabled() || ! $this->company_id) {
            return;
        }
        // Rahasia tidak pernah masuk jejak audit.
        foreach (['token', 'portal_token', 'secret', 'pin', 'password', 'signature'] as $hidden) {
            if (array_key_exists($hidden, $changes)) {
                $changes[$hidden] = '•••';
            }
        }
        AuditLog::withoutGlobalScopes()->create([
            'company_id' => $this->company_id,
            'user_id' => auth()->id(),
            'auditable_type' => static::class,
            'auditable_id' => $this->getKey(),
            'event' => $event,
            'label' => $this->label(),
            'changes' => $changes,
            'ip' => app()->runningInConsole() ? null : request()->ip(),
        ]);
    }
}
