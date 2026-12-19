<?php

namespace App\Concerns;

use App\Models\Attachment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * For the models that files can be attached to. The attachments (and their files) go when the model goes, also when
 * the database removes the items below it on its own: an epic takes the attachments of its features and tasks with it.
 */
trait HasAttachments
{
    public static function bootHasAttachments(): void
    {
        static::deleting(function (Model $model): void {
            $model->deleteAttachments();
        });
    }

    /** @return MorphMany<Attachment, $this> */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable')->orderBy('attachments.created_at')->orderBy('attachments.id');
    }

    public function deleteAttachments(): void
    {
        Attachment::withoutGlobalScopes()
            ->where(function (Builder $query): void {
                $query->where(fn (Builder $own) => $own
                    ->where('attachable_type', $this->getMorphClass())
                    ->where('attachable_id', $this->getKey()));

                foreach ($this->attachableDescendants() as $class => $ids) {
                    $query->orWhere(fn (Builder $below) => $below
                        ->where('attachable_type', (new $class)->getMorphClass())
                        ->whereIn('attachable_id', $ids));
                }
            })
            ->get()
            ->each->delete();
    }

    /**
     * The models below this one that carry attachments too, with the ids of the ones that belong to it.
     *
     * @return array<class-string<Model>, QueryBuilder>
     */
    protected function attachableDescendants(): array
    {
        return [];
    }
}
