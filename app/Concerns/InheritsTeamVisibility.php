<?php

namespace App\Concerns;

use App\Support\TeamAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * For the models that sit under an epic or a template: they are visible exactly when their parent is.
 * The model names its parent in `teamVisibilityParent()` as [parent class, foreign key].
 */
trait InheritsTeamVisibility
{
    public static function bootInheritsTeamVisibility(): void
    {
        static::addGlobalScope('visible_to_user_teams', function (Builder $builder): void {
            if (TeamAccess::user() === null) {
                return;
            }

            [$parent, $foreignKey] = static::teamVisibilityParent();

            $builder->whereIn($builder->getModel()->qualifyColumn($foreignKey), $parent::query()->select('id'));
        });
    }

    /** @return array{class-string<Model>, string} */
    abstract protected static function teamVisibilityParent(): array;
}
