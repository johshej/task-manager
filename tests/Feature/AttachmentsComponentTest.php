<?php

use App\Models\Attachment;
use App\Models\Epic;
use App\Models\Feature;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Storage::fake(config('attachments.disk'));

    $this->user = User::factory()->create(['name' => 'Alice Example']);
    $this->epic = Epic::factory()->forUser($this->user)->create(['status' => 'active']);
    $this->feature = Feature::factory()->for($this->epic)->create();
    $this->task = Task::factory()->for($this->feature)->create();
    $this->actingAs($this->user);
});

test('files chosen, dropped or pasted are attached to the task', function () {
    Livewire::test('attachments', ['kind' => 'tasks', 'attachableId' => $this->task->id])
        ->set('uploads', [UploadedFile::fake()->image('Screenshot(2).png'), UploadedFile::fake()->create('notes.pdf', 40)])
        ->assertHasNoErrors()
        ->assertSet('uploads', [])
        ->assertSee('Screenshot(2).png')
        ->assertSee('notes.pdf')
        ->assertSee('Alice Example');

    expect($this->task->attachments()->pluck('name')->all())->toBe(['Screenshot(2).png', 'notes.pdf']);
    expect(Attachment::firstOrFail()->uploaded_by_user_id)->toBe($this->user->id);
    Storage::disk(config('attachments.disk'))->assertExists(Attachment::firstOrFail()->path);
});

test('the same component attaches to a feature and to an epic', function () {
    Livewire::test('attachments', ['kind' => 'features', 'attachableId' => $this->feature->id])
        ->set('uploads', [UploadedFile::fake()->image('feature.png')]);
    Livewire::test('attachments', ['kind' => 'epics', 'attachableId' => $this->epic->id])
        ->set('uploads', [UploadedFile::fake()->image('epic.png')]);

    expect($this->feature->attachments()->pluck('name')->all())->toBe(['feature.png'])
        ->and($this->epic->attachments()->pluck('name')->all())->toBe(['epic.png']);
});

test('a file of a kind that cannot be attached is refused and the others still go through', function () {
    Livewire::test('attachments', ['kind' => 'tasks', 'attachableId' => $this->task->id])
        ->set('uploads', [UploadedFile::fake()->create('page.html', 5), UploadedFile::fake()->image('fine.png')])
        ->assertHasErrors(['uploads'])
        ->assertSee('page.html')
        ->assertSee('cannot be attached')
        ->assertSee('fine.png');

    expect($this->task->attachments()->pluck('name')->all())->toBe(['fine.png']);
});

test('a file above 20 MB is refused', function () {
    Livewire::test('attachments', ['kind' => 'tasks', 'attachableId' => $this->task->id])
        ->set('uploads', [UploadedFile::fake()->create('huge.pdf', 20481)])
        ->assertHasErrors(['uploads.0']);

    expect(Attachment::count())->toBe(0);
});

test('an attachment can be deleted and its file goes with it', function () {
    $component = Livewire::test('attachments', ['kind' => 'tasks', 'attachableId' => $this->task->id])
        ->set('uploads', [UploadedFile::fake()->image('gone.png')]);
    $attachment = Attachment::firstOrFail();

    $component->call('deleteAttachment', $attachment->id)->assertDontSee('gone.png');

    expect(Attachment::count())->toBe(0);
    Storage::disk(config('attachments.disk'))->assertMissing($attachment->path);
});

test('an attachment of another item cannot be deleted through the component', function () {
    $other = Task::factory()->for($this->feature)->create();
    Livewire::test('attachments', ['kind' => 'tasks', 'attachableId' => $other->id])
        ->set('uploads', [UploadedFile::fake()->image('other.png')]);
    $attachment = Attachment::firstOrFail();

    expect(fn () => Livewire::test('attachments', ['kind' => 'tasks', 'attachableId' => $this->task->id])->call('deleteAttachment', $attachment->id))
        ->toThrow(ModelNotFoundException::class);

    expect(Attachment::count())->toBe(1);
});

test('the item the files belong to cannot be changed from the browser', function () {
    $component = Livewire::test('attachments', ['kind' => 'tasks', 'attachableId' => $this->task->id]);
    $otherTask = Task::factory()->for($this->feature)->create();

    expect(fn () => $component->set('attachableId', $otherTask->id))->toThrow(CannotUpdateLockedPropertyException::class);
    expect(fn () => $component->set('kind', 'epics'))->toThrow(CannotUpdateLockedPropertyException::class);
});

test('the component is not found for an item of a team the user is not in', function () {
    $outsider = User::factory()->create();
    $this->actingAs($outsider);

    expect(fn () => Livewire::test('attachments', ['kind' => 'tasks', 'attachableId' => $this->task->id]))
        ->toThrow(ModelNotFoundException::class);
});

test('only the kinds of item that carry attachments are accepted', function () {
    Livewire::test('attachments', ['kind' => 'users', 'attachableId' => $this->user->id])->assertStatus(404);
});

test('the board dialogs of an epic, a feature and a task show the attachments', function () {
    $this->task->attachments()->create(['name' => 'task-file.png', 'path' => 'attachments/x', 'mime_type' => 'image/png', 'size' => 10]);
    $this->feature->attachments()->create(['name' => 'feature-file.png', 'path' => 'attachments/y', 'mime_type' => 'image/png', 'size' => 10]);
    $this->epic->attachments()->create(['name' => 'epic-file.png', 'path' => 'attachments/z', 'mime_type' => 'image/png', 'size' => 10]);

    $this->get(route('epics.board.task', [$this->epic, $this->task]))->assertOk()->assertSee('task-file.png')->assertSee('epic-file.png');
    $this->get(route('epics.board.feature', [$this->epic, $this->feature]))->assertOk()->assertSee('feature-file.png');
});

test('the upload limit of the browser upload is as large as the largest attachment', function () {
    expect(config('livewire.temporary_file_upload.rules'))->toContain('max:'.config('attachments.maximum_kilobytes'));
});
