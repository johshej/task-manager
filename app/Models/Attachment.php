<?php

namespace App\Models;

use App\Support\AttachmentTypes;
use App\Support\TeamAccess;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\Storage;

/**
 * A file attached to an epic, a feature or a task. It is seen by exactly those who see the item it is attached to.
 */
#[Fillable(['name', 'path', 'mime_type', 'size', 'uploaded_by_user_id', 'uploaded_by_name'])]
class Attachment extends Model
{
    use HasUuids;

    protected static function booted(): void
    {
        static::addGlobalScope('visible_to_user_teams', function (Builder $builder): void {
            if (TeamAccess::user() === null) {
                return;
            }

            $builder->where(function (Builder $query): void {
                foreach ([Epic::class, Feature::class, Task::class] as $attachableClass) {
                    $query->orWhere(fn (Builder $inner) => $inner
                        ->where('attachments.attachable_type', (new $attachableClass)->getMorphClass())
                        ->whereIn('attachments.attachable_id', $attachableClass::query()->select('id')));
                }
            });
        });

        static::deleted(function (Attachment $attachment): void {
            Storage::disk(config('attachments.disk'))->delete($attachment->path);
        });
    }

    protected function casts(): array
    {
        return [
            'size' => 'integer',
        ];
    }

    /** @return MorphTo<Model, $this> */
    public function attachable(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsTo<User, $this> */
    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by_user_id');
    }

    public function isImage(): bool
    {
        return AttachmentTypes::isImage($this->mime_type);
    }

    public function isViewableInBrowser(): bool
    {
        return AttachmentTypes::isViewableInBrowser($this->mime_type);
    }

    /** The kind of item it is attached to: epic, feature or task. */
    public function attachableKind(): string
    {
        return strtolower(class_basename($this->attachable_type));
    }
}
