<?php

use App\Enums\EpicStatus;
use App\Enums\FeatureStatus;
use App\Enums\HistoryAction;
use App\Enums\TaskStatus;
use App\Models\Epic;
use App\Models\Feature;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Livewire\Livewire;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create(['name' => 'Alice Example']);
    $this->token = $this->user->createToken('test')->plainTextToken;
    $this->epic = Epic::factory()->forUser($this->user)->create();
    $this->feature = Feature::factory()->for($this->epic)->create(['status' => FeatureStatus::Todo, 'assigned_to' => null]);
});

test('a task created through the api is assigned to the logged in user', function () {
    $this->withToken($this->token)
        ->postJson('/api/v1/tasks', ['feature_id' => $this->feature->id, 'title' => 'New task', 'status' => 'todo', 'order_index' => 0])
        ->assertCreated()
        ->assertJsonPath('data.assigned_to', $this->user->id);
});

test('a feature created through the api is assigned to the logged in user', function () {
    $this->withToken($this->token)
        ->postJson('/api/v1/features', ['epic_id' => $this->epic->id, 'name' => 'New feature', 'status' => 'todo', 'order_index' => 0])
        ->assertCreated()
        ->assertJsonPath('data.assigned_to', $this->user->id);
});

test('an explicit assignee is kept when creating a task', function () {
    $other = User::factory()->create();
    joinTeamOf($other, $this->user);

    $this->withToken($this->token)
        ->postJson('/api/v1/tasks', ['feature_id' => $this->feature->id, 'title' => 'New task', 'status' => 'todo', 'order_index' => 0, 'assigned_to' => $other->id])
        ->assertCreated()
        ->assertJsonPath('data.assigned_to', $other->id);
});

test('starting a task puts the ai on it and leaves the user assigned', function () {
    $task = Task::factory()->for($this->feature)->create(['status' => TaskStatus::Todo, 'assigned_to' => $this->user->id]);

    $this->withToken($this->token)
        ->patchJson("/api/v1/tasks/{$task->id}/status", ['status' => 'active', 'assigned_ai' => 'AI: Claude - Opus Plan Mode'])
        ->assertSuccessful()
        ->assertJsonPath('data.assigned_ai', 'AI: Claude - Opus Plan Mode')
        ->assertJsonPath('data.assigned_to', $this->user->id);

    expect($task->fresh()->assigneeLabel())->toBe('AI: Claude - Opus Plan Mode');
});

test('the ai stays on a task while it builds and runs automated tests', function (string $status) {
    $task = Task::factory()->for($this->feature)->create(['status' => TaskStatus::Active, 'assigned_ai' => 'AI: Claude - Opus']);

    $this->withToken($this->token)
        ->patchJson("/api/v1/tasks/{$task->id}/status", ['status' => $status])
        ->assertSuccessful()
        ->assertJsonPath('data.assigned_ai', 'AI: Claude - Opus');
})->with(['building_automated_tests', 'running_automated_tests']);

test('the task goes back to the user when the ai is done', function (string $status) {
    $task = Task::factory()->for($this->feature)->create([
        'status' => TaskStatus::Active,
        'assigned_to' => $this->user->id,
        'assigned_ai' => 'AI: Claude - Opus',
    ]);

    $this->withToken($this->token)
        ->patchJson("/api/v1/tasks/{$task->id}/status", ['status' => $status])
        ->assertSuccessful()
        ->assertJsonPath('data.assigned_ai', null)
        ->assertJsonPath('data.assigned_to', $this->user->id);

    expect($task->fresh()->assigneeLabel())->toBe('Alice Example');
})->with(['done', 'blocked', 'todo', 'merged_to_staging']);

test('the ai can be taken off a task without changing its status', function () {
    $task = Task::factory()->for($this->feature)->create(['status' => TaskStatus::Active, 'assigned_ai' => 'AI: Claude - Opus']);

    $this->withToken($this->token)
        ->patchJson("/api/v1/tasks/{$task->id}/assign", ['assigned_ai' => null])
        ->assertSuccessful()
        ->assertJsonPath('data.assigned_ai', null);

    expect($task->fresh()->status)->toBe(TaskStatus::Active);
    $this->assertDatabaseHas('task_histories', ['task_id' => $task->id, 'action' => HistoryAction::Assigned->value]);
});

test('a feature can be assigned and the ai goes off it when it is done', function () {
    $this->withToken($this->token)
        ->putJson("/api/v1/features/{$this->feature->id}", ['status' => 'active', 'assigned_to' => $this->user->id, 'assigned_ai' => 'AI: Claude - Opus'])
        ->assertSuccessful()
        ->assertJsonPath('data.assigned_to', $this->user->id)
        ->assertJsonPath('data.assigned_ai', 'AI: Claude - Opus');

    $this->withToken($this->token)
        ->putJson("/api/v1/features/{$this->feature->id}", ['status' => 'done'])
        ->assertSuccessful()
        ->assertJsonPath('data.assigned_to', $this->user->id)
        ->assertJsonPath('data.assigned_ai', null);
});

test('assigning a feature is recorded in its history', function () {
    $other = User::factory()->create();
    joinTeamOf($other, $this->user);

    $this->withToken($this->token)
        ->putJson("/api/v1/features/{$this->feature->id}", ['assigned_to' => $other->id])
        ->assertSuccessful();

    $this->assertDatabaseHas('feature_histories', ['feature_id' => $this->feature->id, 'action' => HistoryAction::Assigned->value]);
});

test('the board shows who a task and a feature are assigned to', function () {
    $feature = Feature::factory()->for($this->epic)->create(['assigned_to' => $this->user->id]);
    Task::factory()->for($feature)->create(['title' => 'Human task', 'assigned_to' => $this->user->id]);
    Task::factory()->for($feature)->create(['title' => 'Robot task', 'assigned_to' => $this->user->id, 'assigned_ai' => 'AI: Claude - Opus Plan Mode']);

    $this->actingAs($this->user);

    Livewire::test('pages::epics.⚡show', ['epic' => $this->epic])
        ->assertSee('Alice Example')
        ->assertSee('AI: Claude - Opus Plan Mode');
});

test('the add task and add feature forms default to the logged in user', function () {
    $this->actingAs($this->user);

    Livewire::test('pages::epics.⚡show', ['epic' => $this->epic])
        ->call('openAddTask', $this->feature->id)
        ->assertSet('newTaskAssignedTo', $this->user->id)
        ->call('openAddFeature')
        ->assertSet('newFeatureAssignedTo', $this->user->id);
});

test('a task created on the board is assigned to the chosen user', function () {
    $other = User::factory()->create();
    joinTeamOf($other, $this->user);
    $this->actingAs($this->user);

    Livewire::test('pages::epics.⚡show', ['epic' => $this->epic])
        ->call('openAddTask', $this->feature->id)
        ->set('newTaskTitle', 'Board task')
        ->set('newTaskAssignedTo', $other->id)
        ->call('createTask')
        ->assertHasNoErrors();

    expect(Task::where('title', 'Board task')->value('assigned_to'))->toBe($other->id);
});

test('a task and a feature can be reassigned and unassigned on the board', function () {
    $other = User::factory()->create();
    joinTeamOf($other, $this->user);
    $task = Task::factory()->for($this->feature)->create(['assigned_to' => $this->user->id, 'status' => TaskStatus::Todo]);
    $this->actingAs($this->user);

    $component = Livewire::test('pages::epics.⚡show', ['epic' => $this->epic])
        ->call('openTask', $task->id)
        ->assertSet('editTaskAssignedTo', $this->user->id)
        ->set('editTaskAssignedTo', $other->id)
        ->call('saveTask')
        ->assertHasNoErrors();

    expect($task->fresh()->assigned_to)->toBe($other->id);

    $component
        ->call('openEditFeature', $this->feature->id)
        ->set('editFeatureAssignedTo', $other->id)
        ->call('updateFeature')
        ->assertHasNoErrors();

    expect($this->feature->fresh()->assigned_to)->toBe($other->id);

    Livewire::test('pages::epics.⚡show', ['epic' => $this->epic])
        ->call('openEditFeature', $this->feature->id)
        ->set('editFeatureAssignedTo', '')
        ->call('updateFeature');

    expect($this->feature->fresh()->assigned_to)->toBeNull();
});

test('an epic created through the api is assigned to the logged in user', function () {
    $this->withToken($this->token)
        ->postJson('/api/v1/epics', ['name' => 'New epic'])
        ->assertCreated()
        ->assertJsonPath('data.assigned_to', $this->user->id);
});

test('an epic can be assigned through the api and its history records it', function () {
    $other = User::factory()->create();
    joinTeamOf($other, $this->user);

    $this->withToken($this->token)
        ->putJson("/api/v1/epics/{$this->epic->id}", ['assigned_to' => $other->id])
        ->assertSuccessful()
        ->assertJsonPath('data.assigned_to', $other->id);

    $this->assertDatabaseHas('epic_histories', ['epic_id' => $this->epic->id, 'action' => HistoryAction::Assigned->value]);
});

test('the epics page shows the assignee and defaults new epics to the logged in user', function () {
    Epic::factory()->forUser($this->user)->create(['name' => 'Assigned epic', 'assigned_to' => $this->user->id, 'status' => EpicStatus::Active]);
    $this->actingAs($this->user);

    Livewire::test('pages::epics.⚡index')
        ->assertSee('Alice Example')
        ->assertSet('assignedTo', $this->user->id);
});

test('an epic created on the epics page is assigned to the chosen user', function () {
    $other = User::factory()->create();
    joinTeamOf($other, $this->user);
    $this->actingAs($this->user);

    Livewire::test('pages::epics.⚡index')
        ->set('name', 'Page epic')
        ->set('assignedTo', $other->id)
        ->call('createEpic')
        ->assertHasNoErrors();

    expect(Epic::where('name', 'Page epic')->value('assigned_to'))->toBe($other->id);
});

test('an epic can be reassigned and unassigned on its board', function () {
    $other = User::factory()->create();
    joinTeamOf($other, $this->user);
    $epic = Epic::factory()->forUser($this->user)->create(['assigned_to' => $this->user->id, 'status' => EpicStatus::Active]);
    $this->actingAs($this->user);

    Livewire::test('pages::epics.⚡show', ['epic' => $epic])
        ->call('openEditEpic')
        ->assertSet('editEpicAssignedTo', $this->user->id)
        ->set('editEpicAssignedTo', $other->id)
        ->call('updateEpic')
        ->assertHasNoErrors();

    expect($epic->fresh()->assigned_to)->toBe($other->id);

    Livewire::test('pages::epics.⚡show', ['epic' => $epic->fresh()])
        ->call('openEditEpic')
        ->set('editEpicAssignedTo', '')
        ->call('updateEpic');

    expect($epic->fresh()->assigned_to)->toBeNull();
});
