<?php

namespace App\Models;

use App\Concerns\BelongsToTeams;
use App\Concerns\HasAssignee;
use App\Enums\EpicStatus;
use App\Observers\EpicObserver;
use Database\Factories\EpicFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[ObservedBy(EpicObserver::class)]
#[Fillable(['name', 'description', 'repository_url', 'status', 'assigned_to', 'assigned_ai', 'order_index', 'tdd', 'ai_mode', 'environment', 'new_features_to_top', 'new_tasks_to_top'])]
class Epic extends Model
{
    /** @use HasFactory<EpicFactory> */
    use BelongsToTeams, HasAssignee, HasFactory, HasUuids;

    protected function casts(): array
    {
        return [
            'status' => EpicStatus::class,
            'tdd' => 'boolean',
            'new_features_to_top' => 'boolean',
            'new_tasks_to_top' => 'boolean',
        ];
    }

    /** @return HasMany<Feature, $this> */
    public function features(): HasMany
    {
        return $this->hasMany(Feature::class);
    }

    /** @return HasMany<TestMatrix, $this> */
    public function testMatrices(): HasMany
    {
        return $this->hasMany(TestMatrix::class)->orderBy('order_index');
    }

    /** @return HasMany<EpicHistory, $this> */
    public function history(): HasMany
    {
        return $this->hasMany(EpicHistory::class)->orderByDesc('created_at');
    }
}
