<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * A file or a link added to a finished task or sub-task. Files are kept on the private disk and only handed out by
 * TaskAttachmentController, to the people who may see the task. The kinds of file are the Chat's (ChatAttachment).
 */
class TaskAttachment extends Model
{
    public const MAX_KB = 10 * 1024;

    /** Files and links together, per task */
    public const MAX_PER_TASK = 20;

    protected $fillable = ['project_task_id', 'user_id', 'name', 'url', 'disk', 'path', 'mime', 'size'];

    protected $casts = ['size' => 'integer'];

    protected static function booted(): void
    {
        static::deleted(function (TaskAttachment $attachment): void {
            if ($attachment->path) {
                Storage::disk($attachment->disk)->delete($attachment->path);
            }
        });
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(ProjectTask::class, 'project_task_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /** Whoever added it, or a super admin */
    public function canBeRemovedBy(?User $user): bool
    {
        return $user !== null
            && ($user->isSuperAdmin() || ($this->user_id !== null && (int) $this->user_id === (int) $user->id));
    }

    /** As the pages read it */
    public function present(?User $viewer): array
    {
        return [
            'id' => $this->id,
            'type' => $this->url ? 'link' : 'file',
            'name' => $this->name,
            'url' => $this->url ?: "/api/task-attachments/{$this->id}",
            'size' => $this->size,
            'user' => $this->user ? ['id' => $this->user->id, 'name' => $this->user->name] : null,
            'created_at' => $this->created_at?->toIso8601String(),
            'can_remove' => $this->canBeRemovedBy($viewer),
        ];
    }
}
