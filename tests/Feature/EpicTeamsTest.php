<?php

use App\Actions\Teams\AssignExistingItemsToTeams;
use App\Enums\EpicStatus;
use App\Enums\HistoryAction;
use App\Models\Epic;
use App\Models\EpicHistory;
use App\Models\EpicTemplate;
use App\Models\Feature;
use App\Models\FeatureTemplate;
use App\Models\Task;
use App\Models\Team;
use App\Models\TestMatrix;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    $this->owner = User::factory()->create(['name' => 'Owner Person']);
    $this->colleague = User::factory()->create(['name' => 'Colleague Person']);
    $this->token = $this->owner->createToken('test')->plainTextToken;
    $this->colleagueToken = $this->colleague->createToken('test')->plainTextToken;

    $this->epic = Epic::factory()->forUser($this->owner)->create(['name' => 'Private epic', 'status' => EpicStatus::Active]);
    $this->feature = Feature::factory()->for($this->epic)->create(['name' => 'Private feature']);
    $this->task = Task::factory()->for($this->feature)->create(['title' => 'Private task']);
    $this->matrix = TestMatrix::factory()->for($this->epic)->create(['name' => 'Private matrix']);
});

/** A second team of the owner, that the colleague joins. */
function sharedTeam(User $owner, User $member): Team
{
    $team = Team::factory()->create(['name' => 'Shared team']);
    $team->members()->attach($owner, ['role' => 'owner']);
    $team->members()->attach($member, ['role' => 'member']);

    return $team;
}

// ── Isolation ─────────────────────────────────────────────────────────────────

test('a user outside the epic teams does not see the epic on the epics page', function () {
    $this->actingAs($this->colleague);

    Livewire::test('pages::epics.index')->assertDontSee('Private epic');

    $this->actingAs($this->owner);

    Livewire::test('pages::epics.index')->assertSee('Private epic');
});

test('a user outside the epic teams cannot open the board, a feature, a task or a test matrix', function () {
    $this->actingAs($this->colleague);

    $this->get(route('epics.board', $this->epic))->assertNotFound();
    $this->get(route('epics.board.feature', [$this->epic, $this->feature]))->assertNotFound();
    $this->get(route('epics.board.task', [$this->epic, $this->task]))->assertNotFound();
    $this->get(route('test-matrices.show', [$this->epic, $this->matrix]))->assertNotFound();
});

test('a user outside the epic teams gets nothing from the api', function () {
    $this->withToken($this->colleagueToken)->getJson('/api/v1/epics')->assertSuccessful()->assertJsonCount(0, 'data');
    $this->withToken($this->colleagueToken)->getJson("/api/v1/epics/{$this->epic->id}")->assertNotFound();
    $this->withToken($this->colleagueToken)->getJson("/api/v1/epics/{$this->epic->id}/features")->assertNotFound();
    $this->withToken($this->colleagueToken)->getJson("/api/v1/features/{$this->feature->id}")->assertNotFound();
    $this->withToken($this->colleagueToken)->getJson("/api/v1/features/{$this->feature->id}/tasks")->assertNotFound();
    $this->withToken($this->colleagueToken)->getJson("/api/v1/tasks/{$this->task->id}")->assertNotFound();
    $this->withToken($this->colleagueToken)->getJson("/api/v1/tasks/{$this->task->id}/history")->assertNotFound();
    $this->withToken($this->colleagueToken)->getJson("/api/v1/test-matrices/{$this->matrix->id}")->assertNotFound();
});

test('a user outside the epic teams cannot change or delete it through the api', function () {
    $this->withToken($this->colleagueToken)->putJson("/api/v1/epics/{$this->epic->id}", ['name' => 'Taken over'])->assertNotFound();
    $this->withToken($this->colleagueToken)->patchJson("/api/v1/tasks/{$this->task->id}/status", ['status' => 'done'])->assertNotFound();
    $this->withToken($this->colleagueToken)->deleteJson("/api/v1/epics/{$this->epic->id}")->assertNotFound();

    expect($this->epic->fresh()->name)->toBe('Private epic');
});

test('a user outside the epic teams cannot add a feature or a task to it through the api', function () {
    $this->withToken($this->colleagueToken)
        ->postJson('/api/v1/features', ['epic_id' => $this->epic->id, 'name' => 'Sneaky', 'status' => 'todo', 'order_index' => 0])
        ->assertUnprocessable();
});

test('a user outside the epic teams cannot add a task, a test matrix or a session to it', function () {
    $this->withToken($this->colleagueToken)
        ->postJson('/api/v1/tasks', ['feature_id' => $this->feature->id, 'title' => 'Sneaky', 'status' => 'todo', 'order_index' => 0])
        ->assertUnprocessable();

    $this->withToken($this->colleagueToken)
        ->postJson('/api/v1/test-matrices', ['epic_id' => $this->epic->id, 'name' => 'Sneaky'])
        ->assertUnprocessable();

    $this->withToken($this->colleagueToken)
        ->postJson('/api/v1/sessions', ['daemon_url' => 'http://localhost:1234', 'project_path' => '/tmp', 'epic_id' => $this->epic->id])
        ->assertUnprocessable();

    expect(Task::withoutGlobalScopes()->count())->toBe(1)->and(TestMatrix::withoutGlobalScopes()->count())->toBe(1);
});

test('a team member sees the epic and everything under it', function () {
    $team = sharedTeam($this->owner, $this->colleague);
    $this->epic->teams()->attach($team);

    $this->withToken($this->colleagueToken)->getJson("/api/v1/epics/{$this->epic->id}")->assertSuccessful();
    $this->withToken($this->colleagueToken)->getJson("/api/v1/tasks/{$this->task->id}")->assertSuccessful();
    $this->withToken($this->colleagueToken)->getJson("/api/v1/test-matrices/{$this->matrix->id}")->assertSuccessful();

    $this->actingAs($this->colleague);

    Livewire::test('pages::epics.index')->assertSee('Private epic');
    $this->get(route('epics.board', $this->epic))->assertOk();
});

test('an epic in several teams is seen by the members of each of them', function () {
    $other = User::factory()->create();
    $this->epic->teams()->attach($other->currentTeam);

    $this->withToken($other->createToken('test')->plainTextToken)->getJson("/api/v1/epics/{$this->epic->id}")->assertSuccessful();
    app('auth')->forgetGuards();
    $this->withToken($this->token)->getJson("/api/v1/epics/{$this->epic->id}")->assertSuccessful();
    app('auth')->forgetGuards();
    $this->withToken($this->colleagueToken)->getJson("/api/v1/epics/{$this->epic->id}")->assertNotFound();
});

test('templates are only seen by the teams they belong to', function () {
    $this->actingAs($this->owner);
    $epicTemplate = EpicTemplate::factory()->create(['name' => 'Owner epic template']);
    $featureTemplate = FeatureTemplate::factory()->create(['name' => 'Owner feature template']);

    expect($epicTemplate->teams()->pluck('teams.id')->all())->toBe([$this->owner->currentTeam->id]);

    Livewire::test('pages::templates.index')->assertSee('Owner epic template')->assertSee('Owner feature template');

    $this->actingAs($this->colleague);

    Livewire::test('pages::templates.index')->assertDontSee('Owner epic template')->assertDontSee('Owner feature template');
    $this->get(route('templates.feature', $featureTemplate))->assertNotFound();
});

test('nothing is limited when no user is acting', function () {
    expect(Epic::count())->toBe(1)->and(Task::count())->toBe(1);
});

// ── Default team ──────────────────────────────────────────────────────────────

test('a new epic goes to the active team in the team switcher', function () {
    $this->withToken($this->token)
        ->postJson('/api/v1/epics', ['name' => 'In the personal team'])
        ->assertCreated()
        ->assertJsonPath('data.team_ids', [$this->owner->currentTeam->id]);

    $team = sharedTeam($this->owner, $this->colleague);
    $this->owner->switchTeam($team);
    app('auth')->forgetGuards();

    $this->withToken($this->token)
        ->postJson('/api/v1/epics', ['name' => 'In the shared team'])
        ->assertCreated()
        ->assertJsonPath('data.team_ids', [$team->id]);
});

test('the epics page starts new epics in the active team and lets the user pick more teams', function () {
    $team = sharedTeam($this->owner, $this->colleague);
    $personal = $this->owner->currentTeam;
    $this->owner->switchTeam($team);
    $this->actingAs($this->owner);

    Livewire::test('pages::epics.index')
        ->assertSet('teamIds', [$team->id])
        ->set('name', 'Two teams')
        ->set('teamIds', [$team->id, $personal->id])
        ->call('createEpic')
        ->assertHasNoErrors();

    expect(Epic::where('name', 'Two teams')->first()->teams->pluck('id')->sort()->values()->all())
        ->toBe(collect([$team->id, $personal->id])->sort()->values()->all());
});

test('an epic needs at least one team and only teams the user is in', function () {
    $this->actingAs($this->owner);

    Livewire::test('pages::epics.index')
        ->set('name', 'No team')
        ->set('teamIds', [])
        ->call('createEpic')
        ->assertHasErrors(['teamIds'])
        ->set('teamIds', [$this->colleague->currentTeam->id])
        ->call('createEpic')
        ->assertHasErrors(['teamIds.0']);

    expect(Epic::where('name', 'No team')->exists())->toBeFalse();
});

test('the epic board lets the user change the teams of the epic', function () {
    $team = sharedTeam($this->owner, $this->colleague);
    $this->actingAs($this->owner);

    Livewire::test('pages::epics.show', ['epic' => $this->epic])
        ->call('openEditEpic')
        ->assertSet('editEpicTeamIds', [$this->owner->currentTeam->id])
        ->set('editEpicTeamIds', [$this->owner->currentTeam->id, $team->id])
        ->call('updateEpic')
        ->assertHasNoErrors();

    expect($this->epic->teams()->count())->toBe(2);
    $this->withToken($this->colleagueToken)->getJson("/api/v1/epics/{$this->epic->id}")->assertSuccessful();
});

// ── Teams through the api ─────────────────────────────────────────────────────

test('the api creates an epic in the given teams and only accepts teams the user is in', function () {
    $team = sharedTeam($this->owner, $this->colleague);

    $this->withToken($this->token)
        ->postJson('/api/v1/epics', ['name' => 'Chosen teams', 'team_ids' => [$team->id]])
        ->assertCreated()
        ->assertJsonPath('data.team_ids', [$team->id]);

    $this->withToken($this->token)
        ->postJson('/api/v1/epics', ['name' => 'Foreign team', 'team_ids' => [$this->colleague->currentTeam->id]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['team_ids.0']);
});

test('changing the teams never removes a team the user is not in', function () {
    $foreign = $this->colleague->currentTeam;
    $this->epic->teams()->attach($foreign);
    $team = sharedTeam($this->owner, $this->colleague);

    $this->withToken($this->token)
        ->putJson("/api/v1/epics/{$this->epic->id}", ['team_ids' => [$team->id]])
        ->assertSuccessful();

    expect($this->epic->teams()->pluck('teams.id')->sort()->values()->all())
        ->toBe(collect([$foreign->id, $team->id])->sort()->values()->all());
});

// ── Who can be assigned ───────────────────────────────────────────────────────

test('only people who share a team with the user can be assigned through the api', function () {
    $this->withToken($this->token)
        ->patchJson("/api/v1/tasks/{$this->task->id}/assign", ['assigned_to' => $this->colleague->id])
        ->assertUnprocessable();

    $team = sharedTeam($this->owner, $this->colleague);
    $this->epic->teams()->attach($team);

    $this->withToken($this->token)
        ->patchJson("/api/v1/tasks/{$this->task->id}/assign", ['assigned_to' => $this->colleague->id])
        ->assertSuccessful();
});

test('the assignee lists only offer the members of the epic teams', function () {
    $this->actingAs($this->owner);

    Livewire::test('pages::epics.show', ['epic' => $this->epic])
        ->assertSee('Owner Person')
        ->assertDontSee('Colleague Person');

    Livewire::test('pages::epics.index')
        ->assertSee('Owner Person')
        ->assertDontSee('Colleague Person');

    $this->epic->teams()->attach(sharedTeam($this->owner, $this->colleague));

    Livewire::test('pages::epics.show', ['epic' => $this->epic])->assertSee('Colleague Person');
});

// ── Existing epics when teams were introduced ─────────────────────────────────

test('existing epics go to the team of whoever created them and otherwise to the earliest user', function () {
    DB::table('teamables')->delete();

    $createdByColleague = Epic::factory()->create(['name' => 'Made by the colleague']);
    EpicHistory::create([
        'epic_id' => $createdByColleague->id,
        'changed_by_user_id' => $this->colleague->id,
        'actor_type' => 'user',
        'action' => HistoryAction::Created,
    ]);
    EpicHistory::where('epic_id', $createdByColleague->id)->whereNull('changed_by_user_id')->delete();

    $withoutHistory = Epic::factory()->create(['name' => 'Old epic']);
    EpicHistory::where('epic_id', $withoutHistory->id)->delete();

    $epicTemplate = EpicTemplate::factory()->create();
    $featureTemplate = FeatureTemplate::factory()->create();

    (new AssignExistingItemsToTeams)();

    $teamOf = fn (Epic|EpicTemplate|FeatureTemplate $item) => $item->teams()->pluck('teams.id')->all();

    expect($teamOf($createdByColleague))->toBe([$this->colleague->currentTeam->id])
        ->and($teamOf($withoutHistory))->toBe([$this->owner->currentTeam->id])
        ->and($teamOf($this->epic))->toBe([$this->owner->currentTeam->id])
        ->and($teamOf($epicTemplate))->toBe([$this->owner->currentTeam->id])
        ->and($teamOf($featureTemplate))->toBe([$this->owner->currentTeam->id]);
});

test('assigning existing epics to teams does nothing when there are no users', function () {
    DB::table('teamables')->delete();
    DB::table('team_members')->delete();
    DB::table('users')->delete();

    (new AssignExistingItemsToTeams)();

    expect(DB::table('teamables')->count())->toBe(0);
});
