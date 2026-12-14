<?php

namespace App\Support;

use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Request;

/**
 * Who is acting and which teams they can reach. Epics (and everything under them) are only visible to the members
 * of the teams they belong to; without an acting user (console, queue) nothing is limited.
 */
final class TeamAccess
{
    public static function user(): ?User
    {
        $user = Request::user() ?? Auth::user();

        return $user instanceof User ? $user : null;
    }

    /** The team new epics and templates go to: the user's active team in the team switcher. */
    public static function defaultTeam(User $user): ?Team
    {
        return $user->currentTeam ?? $user->personalTeam() ?? $user->teams()->first();
    }

    /** The ids of the teams the user is a member of, as a subquery. */
    public static function teamIds(User $user): Builder
    {
        return DB::table('team_members')
            ->join('teams', 'teams.id', '=', 'team_members.team_id')
            ->whereNull('teams.deleted_at')
            ->where('team_members.user_id', $user->getKey())
            ->select('team_members.team_id');
    }

    /** The ids of everyone who is in at least one of the user's teams, as a subquery. */
    public static function colleagueIds(User $user): Builder
    {
        return DB::table('team_members')
            ->whereIn('team_id', self::teamIds($user))
            ->select('user_id');
    }
}
