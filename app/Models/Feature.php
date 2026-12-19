<?php

namespace App\Models;

use App\Concerns\HasAssignee;
use App\Concerns\HasAttachments;
use App\Concerns\InheritsTeamVisibility;
use App\Enums\FeatureStatus;
use App\Observers\FeatureObserver;
use Database\Factories\FeatureFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

#[ObservedBy(FeatureObserver::class)]
#[Fillable(['epic_id', 'name', 'description', 'status', 'assigned_to', 'assigned_ai', 'order_index', 'tdd', 'ai_mode', 'environment'])]
class Feature extends Model
{
    /** @use HasFactory<FeatureFactory> */
    use HasAssignee, HasAttachments, HasFactory, HasUuids, InheritsTeamVisibility;

    protected function casts(): array
    {
        return [
            'status' => FeatureStatus::class,
            'order_index' => 'integer',
            'tdd' => 'boolean',
        ];
    }

    /** @return BelongsTo<Epic, $this> */
    public function epic(): BelongsTo
    {
        return $this->belongsTo(Epic::class);
    }

    /** @return HasMany<Task, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    /** @return HasMany<FeatureHistory, $this> */
    public function history(): HasMany
    {
        return $this->hasMany(FeatureHistory::class)->orderByDesc('created_at');
    }

    public function resolvedTdd(): ?bool
    {
        return $this->tdd ?? $this->epic?->tdd;
    }

    public function resolvedAiMode(): ?string
    {
        return $this->ai_mode ?? $this->epic?->ai_mode;
    }

    public function resolvedEnvironment(): ?string
    {
        return $this->environment ?? $this->epic?->environment;
    }

    /** @return array{class-string<Model>, string} */
    protected static function teamVisibilityParent(): array
    {
        return [Epic::class, 'epic_id'];
    }

    /** @return array<class-string<Model>, QueryBuilder> */
    protected function attachableDescendants(): array
    {
        return [Task::class => DB::table('tasks')->where('feature_id', $this->getKey())->select('id')];
    }
}
