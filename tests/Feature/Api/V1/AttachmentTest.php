<?php

use App\Models\Attachment;
use App\Models\Epic;
use App\Models\Feature;
use App\Models\Task;
use App\Models\User;
use App\Support\AttachmentTypes;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Storage::fake(config('attachments.disk'));

    $this->user = User::factory()->create(['name' => 'Alice Example']);
    $this->token = $this->user->createToken('claude-session')->plainTextToken;
    $this->epic = Epic::factory()->forUser($this->user)->create();
    $this->feature = Feature::factory()->for($this->epic)->create();
    $this->task = Task::factory()->for($this->feature)->create();
    $this->colleague = User::factory()->create();
    $this->colleagueToken = $this->colleague->createToken('test')->plainTextToken;
});

/** The url of the attachments of an epic, a feature or a task. */
function attachmentsUrl(string $kind, Epic|Feature|Task $item): string
{
    return "/api/v1/{$kind}/{$item->id}/attachments";
}

test('the attachment api requires a token', function () {
    $this->getJson(attachmentsUrl('tasks', $this->task))->assertUnauthorized();
    $this->postJson(attachmentsUrl('tasks', $this->task))->assertUnauthorized();
});

test('a file can be attached to an epic, a feature and a task', function (string $kind) {
    $item = ['epics' => $this->epic, 'features' => $this->feature, 'tasks' => $this->task][$kind];

    $this->withToken($this->token)
        ->postJson(attachmentsUrl($kind, $item), ['file' => UploadedFile::fake()->image('Screenshot(3).png')])
        ->assertCreated()
        ->assertJsonPath('data.name', 'Screenshot(3).png')
        ->assertJsonPath('data.attachable_type', rtrim($kind, 's'))
        ->assertJsonPath('data.attachable_id', $item->id)
        ->assertJsonPath('data.mime_type', 'image/png')
        ->assertJsonPath('data.is_image', true)
        ->assertJsonPath('data.uploaded_by_name', 'claude-session');

    $this->withToken($this->token)
        ->getJson(attachmentsUrl($kind, $item))
        ->assertSuccessful()
        ->assertJsonCount(1, 'data');

    $attachment = Attachment::firstOrFail();
    Storage::disk(config('attachments.disk'))->assertExists($attachment->path);
    expect($attachment->uploaded_by_user_id)->toBe($this->user->id);
})->with(['epics', 'features', 'tasks']);

test('the attachments of an item come in the order they were attached', function () {
    foreach (['first.png', 'second.pdf', 'third.txt'] as $name) {
        $this->withToken($this->token)->postJson(attachmentsUrl('tasks', $this->task), ['file' => UploadedFile::fake()->create($name, 5)])->assertCreated();
    }

    $this->withToken($this->token)
        ->getJson(attachmentsUrl('tasks', $this->task))
        ->assertJsonPath('data.0.name', 'first.png')
        ->assertJsonPath('data.1.name', 'second.pdf')
        ->assertJsonPath('data.2.name', 'third.txt');
});

test('an attachment can be shown and its file fetched', function () {
    $this->withToken($this->token)->postJson(attachmentsUrl('tasks', $this->task), ['file' => UploadedFile::fake()->createWithContent('notes.txt', 'hello there')])->assertCreated();
    $attachment = Attachment::firstOrFail();

    $this->withToken($this->token)->getJson("/api/v1/attachments/{$attachment->id}")
        ->assertSuccessful()
        ->assertJsonPath('data.name', 'notes.txt')
        ->assertJsonPath('data.size', 11)
        ->assertJsonPath('data.download_url', url("/api/v1/attachments/{$attachment->id}/download"));

    $response = $this->withToken($this->token)->get("/api/v1/attachments/{$attachment->id}/download")->assertSuccessful();

    expect($response->streamedContent())->toBe('hello there');
});

test('images, pdfs and plain text open in the browser and everything else is downloaded', function (string $name, string $disposition, string $mimeType) {
    $this->withToken($this->token)->postJson(attachmentsUrl('tasks', $this->task), ['file' => UploadedFile::fake()->create($name, 5)])->assertCreated();
    $attachment = Attachment::firstOrFail();

    $response = $this->withToken($this->token)->get("/api/v1/attachments/{$attachment->id}/download")->assertSuccessful();

    expect($response->headers->get('Content-Disposition'))->toStartWith($disposition)
        ->and($response->headers->get('Content-Type'))->toStartWith($mimeType)
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff');
})->with([
    'png' => ['shot.png', 'inline', 'image/png'],
    'pdf' => ['paper.pdf', 'inline', 'application/pdf'],
    'text' => ['notes.txt', 'inline', 'text/plain; charset=utf-8'],
    'word' => ['letter.docx', 'attachment', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
    'csv' => ['data.csv', 'attachment', 'text/csv'],
]);

test('a download can be forced', function () {
    $this->withToken($this->token)->postJson(attachmentsUrl('tasks', $this->task), ['file' => UploadedFile::fake()->image('shot.png')])->assertCreated();
    $attachment = Attachment::firstOrFail();

    $this->withToken($this->token)->get("/api/v1/attachments/{$attachment->id}/download?download=1")
        ->assertSuccessful()
        ->assertHeader('Content-Disposition', 'attachment; filename=shot.png');
});

test('an attachment can be deleted and its file goes with it', function () {
    $this->withToken($this->token)->postJson(attachmentsUrl('tasks', $this->task), ['file' => UploadedFile::fake()->image('shot.png')])->assertCreated();
    $attachment = Attachment::firstOrFail();

    $this->withToken($this->token)->deleteJson("/api/v1/attachments/{$attachment->id}")->assertNoContent();

    expect(Attachment::count())->toBe(0);
    Storage::disk(config('attachments.disk'))->assertMissing($attachment->path);
});

// ── What can be attached ──────────────────────────────────────────────────────

test('every allowed kind of file can be attached', function () {
    foreach (AttachmentTypes::extensions() as $extension) {
        $this->withToken($this->token)
            ->postJson(attachmentsUrl('tasks', $this->task), ['file' => UploadedFile::fake()->create("file.{$extension}", 20)])
            ->assertCreated();
    }

    expect(Attachment::count())->toBe(count(AttachmentTypes::extensions()));
});

test('the extension is matched in any letter case', function () {
    $this->withToken($this->token)
        ->postJson(attachmentsUrl('tasks', $this->task), ['file' => UploadedFile::fake()->create('SCREENSHOT.PNG', 20)])
        ->assertCreated()
        ->assertJsonPath('data.mime_type', 'image/png');
});

test('pages and programs that could run are refused', function (string $name) {
    $this->withToken($this->token)
        ->postJson(attachmentsUrl('tasks', $this->task), ['file' => UploadedFile::fake()->create($name, 20)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['file']);

    expect(Attachment::count())->toBe(0);
})->with(['page.html', 'page.htm', 'drawing.svg', 'script.js', 'shell.php', 'run.sh', 'setup.exe', 'archive.zip', 'noextension']);

test('a file named like an image but ending in a script is refused and one hiding a script is served as the image it says', function () {
    $this->withToken($this->token)
        ->postJson(attachmentsUrl('tasks', $this->task), ['file' => UploadedFile::fake()->create('shot.png.php', 20)])
        ->assertUnprocessable();

    $this->withToken($this->token)
        ->postJson(attachmentsUrl('tasks', $this->task), ['file' => UploadedFile::fake()->createWithContent('shot.php.png', '<?php echo 1;')])
        ->assertCreated();

    $attachment = Attachment::firstOrFail();

    $this->withToken($this->token)->get("/api/v1/attachments/{$attachment->id}/download")
        ->assertHeader('Content-Type', 'image/png')
        ->assertHeader('X-Content-Type-Options', 'nosniff');
    expect($attachment->path)->not->toContain('.php');
});

test('a file can be 20 MB but not more', function () {
    $this->withToken($this->token)
        ->postJson(attachmentsUrl('tasks', $this->task), ['file' => UploadedFile::fake()->create('big.pdf', 20480)])
        ->assertCreated();

    $this->withToken($this->token)
        ->postJson(attachmentsUrl('tasks', $this->task), ['file' => UploadedFile::fake()->create('bigger.pdf', 20481)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['file']);
});

test('a file is needed', function () {
    $this->withToken($this->token)->postJson(attachmentsUrl('tasks', $this->task), [])->assertUnprocessable()->assertJsonValidationErrors(['file']);
    $this->withToken($this->token)->postJson(attachmentsUrl('tasks', $this->task), ['file' => 'not a file'])->assertUnprocessable();
});

test('the name of the file is cleaned', function () {
    $this->withToken($this->token)
        ->postJson(attachmentsUrl('tasks', $this->task), ['file' => UploadedFile::fake()->create("..\\..\\evil/../name\x01.png", 5)])
        ->assertCreated();

    expect(Attachment::firstOrFail()->name)->not->toContain('/')->not->toContain('\\')->toEndWith('.png');
});

// ── Counts on the items ───────────────────────────────────────────────────────

test('epics, features and tasks tell how many attachments they have', function () {
    $this->withToken($this->token)->postJson(attachmentsUrl('tasks', $this->task), ['file' => UploadedFile::fake()->image('a.png')])->assertCreated();
    $this->withToken($this->token)->postJson(attachmentsUrl('tasks', $this->task), ['file' => UploadedFile::fake()->image('b.png')])->assertCreated();
    $this->withToken($this->token)->postJson(attachmentsUrl('features', $this->feature), ['file' => UploadedFile::fake()->image('c.png')])->assertCreated();

    $this->withToken($this->token)->getJson("/api/v1/tasks/{$this->task->id}")->assertJsonPath('data.attachments_count', 2);
    $this->withToken($this->token)->getJson("/api/v1/features/{$this->feature->id}/tasks")->assertJsonPath('data.0.attachments_count', 2);
    $this->withToken($this->token)->getJson("/api/v1/features/{$this->feature->id}")->assertJsonPath('data.attachments_count', 1);
    $this->withToken($this->token)->getJson("/api/v1/epics/{$this->epic->id}/features")->assertJsonPath('data.0.attachments_count', 1);
    $this->withToken($this->token)->getJson("/api/v1/epics/{$this->epic->id}")->assertJsonPath('data.attachments_count', 0);
});

// ── Who can reach them ────────────────────────────────────────────────────────

test('a user outside the teams of the epic reaches nothing of the attachments', function () {
    $this->withToken($this->token)->postJson(attachmentsUrl('tasks', $this->task), ['file' => UploadedFile::fake()->image('secret.png')])->assertCreated();
    $attachment = Attachment::firstOrFail();
    app('auth')->forgetGuards();

    $this->withToken($this->colleagueToken)->getJson(attachmentsUrl('tasks', $this->task))->assertNotFound();
    $this->withToken($this->colleagueToken)->getJson(attachmentsUrl('features', $this->feature))->assertNotFound();
    $this->withToken($this->colleagueToken)->getJson(attachmentsUrl('epics', $this->epic))->assertNotFound();
    $this->withToken($this->colleagueToken)->getJson("/api/v1/attachments/{$attachment->id}")->assertNotFound();
    $this->withToken($this->colleagueToken)->get("/api/v1/attachments/{$attachment->id}/download")->assertNotFound();
    $this->withToken($this->colleagueToken)->deleteJson("/api/v1/attachments/{$attachment->id}")->assertNotFound();
    $this->withToken($this->colleagueToken)
        ->postJson(attachmentsUrl('tasks', $this->task), ['file' => UploadedFile::fake()->image('sneaky.png')])
        ->assertNotFound();

    expect(Attachment::withoutGlobalScopes()->count())->toBe(1);
});

test('a member of a team of the epic reaches the attachments', function () {
    $this->withToken($this->token)->postJson(attachmentsUrl('tasks', $this->task), ['file' => UploadedFile::fake()->image('shared.png')])->assertCreated();
    $attachment = Attachment::firstOrFail();
    joinTeamOf($this->colleague, $this->user);
    $this->epic->teams()->syncWithoutDetaching([$this->user->currentTeam->id]);
    app('auth')->forgetGuards();

    $this->withToken($this->colleagueToken)->getJson(attachmentsUrl('tasks', $this->task))->assertSuccessful()->assertJsonCount(1, 'data');
    $this->withToken($this->colleagueToken)->get("/api/v1/attachments/{$attachment->id}/download")->assertSuccessful();
});

test('the web download needs a login and respects the teams', function () {
    $this->withToken($this->token)->postJson(attachmentsUrl('tasks', $this->task), ['file' => UploadedFile::fake()->image('shot.png')])->assertCreated();
    $attachment = Attachment::firstOrFail();
    app('auth')->forgetGuards();
    $this->flushHeaders();
    $this->flushSession();

    $this->get(route('attachments.show', $attachment))->assertRedirect(route('login'));

    $this->actingAs($this->colleague)->get(route('attachments.show', $attachment))->assertNotFound();

    $this->actingAs($this->user)->get(route('attachments.show', $attachment))->assertSuccessful()->assertHeader('Content-Type', 'image/png');
});

// ── Clean-up ──────────────────────────────────────────────────────────────────

test('the attachments of an item go when the item goes', function (string $kind) {
    $other = Task::factory()->for($this->feature)->create();
    foreach ([$this->task, $other] as $task) {
        $this->withToken($this->token)->postJson(attachmentsUrl('tasks', $task), ['file' => UploadedFile::fake()->image('a.png')])->assertCreated();
    }
    $this->withToken($this->token)->postJson(attachmentsUrl('features', $this->feature), ['file' => UploadedFile::fake()->image('f.png')])->assertCreated();
    $this->withToken($this->token)->postJson(attachmentsUrl('epics', $this->epic), ['file' => UploadedFile::fake()->image('e.png')])->assertCreated();
    $paths = Attachment::pluck('path');

    match ($kind) {
        'task' => $this->task->delete(),
        'feature' => $this->feature->delete(),
        'epic' => $this->epic->delete(),
    };

    $expectedLeft = ['task' => 3, 'feature' => 1, 'epic' => 0][$kind];
    expect(Attachment::withoutGlobalScopes()->count())->toBe($expectedLeft);
    expect($paths->filter(fn ($path) => Storage::disk(config('attachments.disk'))->exists($path))->count())->toBe($expectedLeft);
})->with(['task', 'feature', 'epic']);

test('deleting an item leaves the attachments of other items alone', function () {
    $otherEpic = Epic::factory()->forUser($this->user)->create();
    $this->withToken($this->token)->postJson(attachmentsUrl('epics', $otherEpic), ['file' => UploadedFile::fake()->image('keep.png')])->assertCreated();
    $this->withToken($this->token)->postJson(attachmentsUrl('tasks', $this->task), ['file' => UploadedFile::fake()->image('go.png')])->assertCreated();

    $this->epic->delete();

    expect(Attachment::pluck('name')->all())->toBe(['keep.png']);
});
