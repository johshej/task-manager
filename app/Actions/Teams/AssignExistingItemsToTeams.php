<?php

namespace App\Actions\Teams;

use App\Models\Epic;
use App\Models\EpicTemplate;
use App\Models\FeatureTemplate;
use Illuminate\Support\Facades\DB;

/**
 * Gives every epic and template that exists before teams were introduced to a team, so that nothing disappears:
 * an epic goes to the team of the user who created it (from its history), everything else to the team of the
 * earliest user. Teams a user is in: the personal team first.
 */
class AssignExistingItemsToTeams
{
    public function __invoke(): void
    {
        $fallbackTeamId = $this->fallbackTeamId();

        foreach (DB::table('epics')->pluck('id') as $epicId) {
            $this->assign(Epic::class, $epicId, $this->teamIdOfCreator($epicId) ?? $fallbackTeamId);
        }

        foreach (DB::table('epic_templates')->pluck('id') as $id) {
            $this->assign(EpicTemplate::class, $id, $fallbackTeamId);
        }

        foreach (DB::table('feature_templates')->pluck('id') as $id) {
            $this->assign(FeatureTemplate::class, $id, $fallbackTeamId);
        }
    }

    private function assign(string $modelClass, string $id, ?string $teamId): void
    {
        if ($teamId === null) {
            return;
        }

        DB::table('teamables')->insertOrIgnore([
            'team_id' => $teamId,
            'teamable_type' => (new $modelClass)->getMorphClass(),
            'teamable_id' => $id,
        ]);
    }

    private function fallbackTeamId(): ?string
    {
        $userId = DB::table('users')->orderBy('created_at')->orderBy('id')->value('id');

        return $userId ? $this->teamIdOfUser($userId) : null;
    }

    private function teamIdOfCreator(string $epicId): ?string
    {
        $created = DB::table('epic_histories')
            ->where('epic_id', $epicId)
            ->where('action', 'created')
            ->orderBy('created_at')
            ->first(['changed_by_user_id', 'changed_by_token_id']);

        if ($created === null) {
            return null;
        }

        $userId = $created->changed_by_user_id
            ?? ($created->changed_by_token_id
                ? DB::table('personal_access_tokens')->where('id', $created->changed_by_token_id)->value('tokenable_id')
                : null);

        return $userId ? $this->teamIdOfUser($userId) : null;
    }

    private function teamIdOfUser(string $userId): ?string
    {
        return DB::table('team_members')
            ->join('teams', 'teams.id', '=', 'team_members.team_id')
            ->whereNull('teams.deleted_at')
            ->where('team_members.user_id', $userId)
            ->orderByDesc('teams.is_personal')
            ->orderBy('teams.created_at')
            ->value('teams.id');
    }
}
