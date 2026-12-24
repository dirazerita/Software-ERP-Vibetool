<?php

namespace App\Jobs;

use App\Models\AgentTask;
use App\Models\Company;
use App\Services\AgentService;
use App\Support\Tenant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Mengerjakan satu tugas agen dengan hak akses orang yang memintanya. */
class RunAgent implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(public int $taskId) {}

    public function handle(): void
    {
        $task = AgentTask::withoutGlobalScopes()->find($this->taskId);
        if (! $task) {
            return;
        }
        $before = auth()->user();
        try {
            $task->user ? auth()->setUser($task->user) : auth()->forgetUser();
            Tenant::run(Company::find($task->company_id), fn () => AgentService::run($task));
        } finally {
            $before ? auth()->setUser($before) : auth()->forgetUser();
        }
    }

    /** Proses yang berhenti di tengah jalan tidak dibiarkan tampak masih berjalan. */
    public function failed(): void
    {
        AgentTask::withoutGlobalScopes()->whereKey($this->taskId)->where('status', 'jalan')->update(['status' => 'gagal', 'error' => 'Terhenti di tengah jalan. Coba ulangi.']);
    }
}
