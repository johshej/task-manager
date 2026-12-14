<?php

namespace App\Concerns;

use App\Models\Team;
use App\Models\User;
use App\Support\TeamAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Support\Facades\DB;

/**
 * For the models that belong to one or more teams (epics and templates). The members of those teams are the only
 * ones who can see them, and a new one starts in the acting user's active team.
 */
trait BelongsToTeams
{
    public static function bootBelongsToTeams(): void
    {
        static::addGlobalScope('visible_to_user_teams', function (Builder $builder): void {
            $user = TeamAccess::user();

            if ($user === null) {
                return;
            }

            $model = $builder->getModel();

            $builder->whereIn($model->qualifyColumn($model->getKeyName()), DB::table('teamables')
                ->select('teamable_id')
                ->where('teamable_type', $model->getMorphClass())
                ->whereIn('team_id', TeamAccess::teamIds($user)));
        });

        static::created(function (Model $model): void {
            $user = TeamAccess::user();
            $team = $user ? TeamAccess::defaultTeam($user) : null;

            if ($team !== null) {
                $model->teams()->attach($team->getKey());
            }
        });
    }

    /** @return MorphToMany<Team, $this> */
    public function teams(): MorphToMany
    {
        return $this->morphToMany(Team::class, 'teamable');
    }

    /**
     * Put this in exactly the given teams as far as the user can tell: teams the user is not a member of are
     * left alone, so that someone cannot take the item away from a team they cannot even see.
     *
     * @param  array<int, string>  $teamIds
     */
    public function syncTeamsAs(User $user, array $teamIds): void
    {
        $userTeamIds = TeamAccess::teamIds($user)->pluck('team_id')->all();
        $kept = $this->teams()->pluck('teams.id')->diff($userTeamIds)->all();

        $this->teams()->sync(array_values(array_unique([...$kept, ...$teamIds])));
    }
}
