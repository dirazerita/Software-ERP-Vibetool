<?php

namespace App\Services;

use App\Exceptions\BizException;
use App\Models\Approval;
use App\Models\ApprovalRule;
use App\Models\Document;
use App\Models\ExpenseClaim;
use App\Models\LeaveRequest;
use App\Models\OvertimeRequest;
use App\Models\Payment;
use App\Models\User;
use App\Support\Once;
use App\Support\Perm;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Persetujuan bertingkat menurut jenis dan nilai. */
class ApprovalService
{
    /** Buat permintaan persetujuan bila ada aturan yang kena. true = harus menunggu. */
    public static function request(Model $model, string $type, float $amount = 0): bool
    {
        $rules = ApprovalRule::where('doc_type', $type)->where('is_active', true)->where('min_amount', '<=', $amount)->orderBy('level')->get();
        if ($rules->isEmpty()) {
            return false;
        }
        $model->approvals()->where('status', 'menunggu')->delete();
        foreach ($rules as $rule) {
            Approval::create(['approvable_type' => $model::class, 'approvable_id' => $model->getKey(), 'level' => $rule->level, 'role_id' => $rule->role_id, 'user_id' => $rule->user_id]);
        }
        static::notifyNext($model);

        return true;
    }

    public static function pending(Model $model): ?Approval
    {
        return $model->approvals()->where('status', 'menunggu')->orderBy('level')->first();
    }

    public static function canDecide(Approval $approval, ?User $user = null): bool
    {
        $user ??= auth()->user();
        if (! $user) {
            return false;
        }
        // Hanya giliran tingkat terendah yang masih menunggu.
        $first = Approval::where('approvable_type', $approval->approvable_type)->where('approvable_id', $approval->approvable_id)->where('status', 'menunggu')->min('level');
        if ($approval->status !== 'menunggu' || $approval->level > $first) {
            return false;
        }
        if ($approval->user_id) {
            return $approval->user_id === $user->id;
        }
        if ($approval->role_id) {
            return Perm::role($user)?->id === $approval->role_id || $user->is_super;
        }

        return true;
    }

    public static function decide(Approval $approval, bool $yes, ?string $note = null): void
    {
        Once::run($approval, function () use ($approval, $yes, $note) {
            if (! static::canDecide($approval)) {
                throw new BizException('Persetujuan ini bukan giliran Anda.');
            }
            DB::transaction(function () use ($approval, $yes, $note) {
                $approval->update(['status' => $yes ? 'disetujui' : 'ditolak', 'decided_by' => auth()->id(), 'decided_at' => now(), 'note' => $note]);
                $model = $approval->approvable;
                if (! $yes) {
                    $model->approvals()->where('status', 'menunggu')->update(['status' => 'batal']);
                    $model->update(['status' => 'ditolak']);

                    return;
                }
                if (static::pending($model)) {
                    static::notifyNext($model);

                    return;
                }
                match (true) {
                    $model instanceof Document => DocumentService::confirm($model),
                    $model instanceof Payment => PaymentService::post($model),
                    $model instanceof ExpenseClaim => HrService::approveClaim($model),
                    $model instanceof LeaveRequest => HrService::approveLeave($model),
                    $model instanceof OvertimeRequest => HrService::approveOvertime($model),
                    default => $model->update(['status' => 'disetujui']),
                };
            });
        });
    }

    protected static function notifyNext(Model $model): void
    {
        $next = static::pending($model);
        if (! $next) {
            return;
        }
        $users = $next->user_id
            ? User::whereKey($next->user_id)->get()
            : User::whereHas('companies', fn ($q) => $q->where('companies.id', $model->company_id)->when($next->role_id, fn ($q) => $q->where('company_user.role_id', $next->role_id)))->get();
        foreach ($users as $user) {
            Notification::make()->title('Menunggu persetujuan Anda')->body($model->label())->warning()
                ->actions([Action::make('buka')->label('Buka')->url(url('/app/'.$model->company->slug.'/persetujuan'))])
                ->sendToDatabase($user);
        }
    }
}
