<?php

namespace App\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;

/**
 * Assignee handling shared by tasks and features.
 *
 * `assigned_to` is the user responsible for the item. `assigned_ai` is set while an AI is working on it
 * ("AI: <Client> - <model>"); the user stays untouched, so the item is back with that user once the AI is done.
 */
trait HasAssignee
{
    public static function bootHasAssignee(): void
    {
        static::creating(function (self $model): void {
            $model->assigned_to ??= Request::user()?->getAuthIdentifier() ?? Auth::id();
        });

        static::updating(function (self $model): void {
            if ($model->isDirty('status') && ! $model->isDirty('assigned_ai') && ! $model->status->isBeingWorkedOn()) {
                $model->assigned_ai = null;
            }
        });
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function assigneeLabel(): ?string
    {
        return $this->assigned_ai ?? $this->assignee?->name;
    }
}
