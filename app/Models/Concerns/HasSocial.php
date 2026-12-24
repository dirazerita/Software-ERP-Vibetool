<?php

namespace App\Models\Concerns;

use App\Models\Activity;
use App\Models\Approval;
use App\Models\Attachment;
use App\Models\AuditLog;
use App\Models\Comment;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** Diskusi, lampiran, aktivitas, persetujuan, dan jejak audit yang menempel di data mana pun. */
trait HasSocial
{
    public function comments(): MorphMany
    {
        return $this->morphMany(Comment::class, 'commentable')->latest('id');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable')->latest('id');
    }

    public function activities(): MorphMany
    {
        return $this->morphMany(Activity::class, 'subject')->orderBy('due_at');
    }

    public function approvals(): MorphMany
    {
        return $this->morphMany(Approval::class, 'approvable')->orderBy('level');
    }

    public function audits(): MorphMany
    {
        return $this->morphMany(AuditLog::class, 'auditable')->latest('id');
    }
}
