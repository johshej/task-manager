<?php

use App\Enums\EpicStatus;
use App\Enums\FeatureStatus;
use App\Models\Epic;
use App\Models\EpicTemplate;
use App\Models\FeatureTemplate;
use App\Models\Team;
use App\Models\User;
use App\Rules\AssignableUser;
use App\Support\TeamAccess;
use App\Services\FeatureTemplateApplier;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Epics')] class extends Component {
    public string $name = '';
    public string $description = '';
    public string $repositoryUrl = '';
    public string $tdd = '';
    public string $aiMode = '';
    public string $environment = '';
    public string $assignedTo = '';
    public array $teamIds = [];
    public ?string $selectedEpicTemplateId = null;
    public string $search = '';
    public array $filterStatuses = [];
    public bool $showFilters = false;

    private static function defaultAiMode(): string
    {
        return <<<'EOT'
        You are working inside a task manager. Work is organized in three levels:
        - Epic: the top-level goal (this context)
        - Feature: a deliverable sub-goal within the epic — each feature has its own git branch
        - Task: a concrete unit of work within a feature

        Each feature maps to a git branch named after the feature (slugified). If the branch does not exist, create it before starting work.

        If a feature has no tasks, treat the feature itself as the unit of work — use its name and description as the specification.

        When given a specific feature or task, work only on that. When asked to keep working on available items, use the board/kanban order for this epic to determine priority — features and tasks are ordered by their position on the board (top to bottom within each feature), so work through them in that order, one at a time, creating or switching to the feature branch for each. If you can do no more on a task and it is not done, add status as described below and move to the next one.

        When given a task, read its title, description, and thread history for context. Check the feature it belongs to for scope, and the epic for overall direction.

        When done with a task, update its status and add a note to the thread summarizing what you did, any decisions made, and what to watch out for.

        If a task is blocked or unclear, add a note explaining why and set the status to Blocked — do not guess.

        Follow the TDD setting: if TDD is enabled, write tests before implementation.

        Prefer small, focused changes. Do not modify tasks or features you were not asked to work on.
        EOT;
    }

    public function mount(): void
    {
        $this->aiMode = self::defaultAiMode();
        $this->assignedTo = (string) auth()->id();
        $this->teamIds = $this->defaultTeamIds();

        $prefs = auth()->user()?->preferences ?? [];
        $this->filterStatuses = $prefs['epics_filter_statuses'] ?? [EpicStatus::New->value, EpicStatus::Active->value];
    }

    public function updatedFilterStatuses(): void
    {
        $user = auth()->user();
        if (! $user) {
            return;
        }

        $user->update([
            'preferences' => array_merge($user->preferences ?? [], [
                'epics_filter_statuses' => $this->filterStatuses,
            ]),
        ]);
    }

    public ?string $deletingEpicId = null;

    private function tddNullable(string $value): ?bool
    {
        return $value === '' ? null : (bool) $value;
    }

    public function applyEpicTemplate(string $epicTemplateId): void
    {
        $template = EpicTemplate::findOrFail($epicTemplateId);

        $this->name = $template->name;
        $this->description = $template->description ?? '';
        $this->repositoryUrl = $template->repository_url ?? '';
        $this->tdd = $this->boolToTddString($template->tdd);
        $this->aiMode = $template->ai_mode ?? '';
        $this->environment = $template->environment ?? '';
        $this->selectedEpicTemplateId = $epicTemplateId;
    }

    private function boolToTddString(?bool $value): string
    {
        return match ($value) {
            true => '1',
            false => '0',
            default => '',
        };
    }

    /** @return Collection<int, EpicTemplate> */
    #[Computed]
    public function epicTemplateOptions(): Collection
    {
        return EpicTemplate::orderBy('name')->get(['id', 'name']);
    }

    public function createEpic(): void
    {
        $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'repositoryUrl' => ['nullable', 'regex:/^(https?:\/\/\S+|git@[^:]+:\S+)$/', 'max:500'],
            'tdd' => ['nullable', 'in:0,1'],
            'aiMode' => ['nullable', 'string'],
            'environment' => ['nullable', 'string', 'max:100'],
            'assignedTo' => ['nullable', 'uuid', new AssignableUser],
            'teamIds' => ['required', 'array', 'min:1'],
            'teamIds.*' => ['uuid', Rule::in($this->userTeams->pluck('id')->all())],
        ]);

        $epic = Epic::create([
            'name' => $this->name,
            'description' => $this->description ?: null,
            'repository_url' => $this->repositoryUrl ?: null,
            'status' => EpicStatus::New,
            'order_index' => Epic::count(),
            'tdd' => $this->tddNullable($this->tdd),
            'ai_mode' => $this->aiMode ?: null,
            'environment' => $this->environment ?: null,
            'assigned_to' => $this->assignedTo ?: null,
        ]);

        $epic->syncTeamsAs(auth()->user(), $this->teamIds);

        if ($this->selectedEpicTemplateId) {
            $epicTemplate = EpicTemplate::findOrFail($this->selectedEpicTemplateId);
            $applier = app(FeatureTemplateApplier::class);

            foreach ($epicTemplate->epicTemplateFeatures()->with('featureTemplate')->orderBy('order_index')->get() as $index => $link) {
                $featureTemplate = $link->featureTemplate;

                $feature = $epic->features()->create([
                    'name' => $featureTemplate->name,
                    'description' => $featureTemplate->description,
                    'status' => FeatureStatus::Todo,
                    'order_index' => $index,
                    'tdd' => $featureTemplate->tdd,
                    'ai_mode' => $featureTemplate->ai_mode,
                    'environment' => $featureTemplate->environment,
                ]);

                $applier->apply($featureTemplate, $feature);
            }
        }

        $this->reset('name', 'description', 'repositoryUrl', 'tdd', 'environment', 'selectedEpicTemplateId');
        $this->aiMode = self::defaultAiMode();
        $this->teamIds = $this->defaultTeamIds();
        $this->modal('create-epic')->close();
        Flux::toast(variant: 'success', text: 'Epic created.');
    }

    public function confirmDeleteEpic(string $epicId): void
    {
        $this->deletingEpicId = $epicId;
        $this->modal('delete-epic')->show();
    }

    public function deleteEpic(): void
    {
        Epic::findOrFail($this->deletingEpicId)->delete();
        $this->deletingEpicId = null;
        $this->modal('delete-epic')->close();
        Flux::toast(variant: 'success', text: 'Epic deleted.');
    }

    public function saveEpicAsTemplate(string $epicId): void
    {
        $epic = Epic::with(['features' => fn ($q) => $q->orderBy('order_index')->with(['tasks' => fn ($q) => $q->orderBy('order_index')])])->findOrFail($epicId);

        $epicTemplate = EpicTemplate::create([
            'name' => $epic->name,
            'description' => $epic->description,
            'repository_url' => $epic->repository_url,
            'tdd' => $epic->tdd,
            'ai_mode' => $epic->ai_mode,
            'environment' => $epic->environment,
        ]);

        foreach ($epic->features as $featureIndex => $feature) {
            $featureTemplate = FeatureTemplate::create([
                'name' => $feature->name,
                'description' => $feature->description,
                'tdd' => $feature->tdd,
                'ai_mode' => $feature->ai_mode,
                'environment' => $feature->environment,
            ]);

            foreach ($feature->tasks as $taskIndex => $task) {
                $featureTemplate->tasks()->create([
                    'title' => $task->title,
                    'description' => $task->description,
                    'priority' => $task->priority,
                    'tdd' => $task->tdd,
                    'ai_mode' => $task->ai_mode,
                    'environment' => $task->environment,
                    'order_index' => $taskIndex,
                ]);
            }

            $epicTemplate->epicTemplateFeatures()->create([
                'feature_template_id' => $featureTemplate->id,
                'order_index' => $featureIndex,
            ]);
        }

        Flux::toast(variant: 'success', text: 'Epic saved as template.');
        $this->redirect(route('templates.epic', $epicTemplate), navigate: true);
    }

    public function sortEpics(string $epicId, int $position): void
    {
        $ids = Epic::where('id', '!=', $epicId)
            ->orderBy('order_index')
            ->pluck('id')
            ->toArray();

        array_splice($ids, $position, 0, [$epicId]);

        foreach ($ids as $idx => $id) {
            Epic::where('id', $id)->update(['order_index' => $idx]);
        }

        unset($this->epics);
        $this->dispatch('epic-sorted', id: $epicId);
    }

    public function moveEpicToTop(string $epicId): void
    {
        $this->sortEpics($epicId, 0);
    }

    public function moveEpicToBottom(string $epicId): void
    {
        $this->sortEpics($epicId, Epic::count());
    }

    /** @return Collection<int, User> */
    #[Computed]
    public function assignableUsers(): Collection
    {
        return User::whereIn('id', TeamAccess::colleagueIds(auth()->user()))->orderBy('name')->get(['id', 'name']);
    }

    /** @return Collection<int, Team> */
    #[Computed]
    public function userTeams(): Collection
    {
        return auth()->user()->teams()->orderBy('name')->get();
    }

    /** @return array<int, string> The active team in the team switcher: where a new epic goes unless told otherwise. */
    private function defaultTeamIds(): array
    {
        $team = TeamAccess::defaultTeam(auth()->user());

        return $team ? [$team->id] : [];
    }

    /** @return Collection<int, Epic> */
    #[Computed]
    public function epics(): Collection
    {
        return Epic::withCount('features')
            ->with('assignee', 'teams')
            ->when(count($this->filterStatuses), fn ($q) => $q->whereIn('status', $this->filterStatuses))
            ->when(trim($this->search) !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', '%'.trim($this->search).'%')
                ->orWhere('description', 'like', '%'.trim($this->search).'%')
            ))
            ->orderBy('order_index')
            ->get();
    }
}; ?>

<div class="flex h-full w-full flex-1 flex-col gap-6" data-view="epics-index">
        <div class="flex items-center justify-between">
            <div>
                <flux:heading size="xl">{{ __('Epics') }}</flux:heading>
                <flux:subheading>{{ __('High-level bodies of work broken into features and tasks.') }}</flux:subheading>
            </div>
            <div class="flex items-center gap-2">
                <flux:tooltip content="/">
                    <div class="w-56">
                        <flux:input
                            wire:model.live.debounce.300ms="search"
                            data-search-input
                            size="sm"
                            icon="magnifying-glass"
                            clearable
                            :placeholder="__('Search epics...')"
                            :aria-label="__('Search epics')"
                        />
                    </div>
                </flux:tooltip>
                <flux:tooltip content="F">
                    <flux:button
                        variant="{{ $showFilters ? 'filled' : 'ghost' }}"
                        size="sm"
                        icon="funnel"
                        data-shortcut="toggle-filters"
                        wire:click="$toggle('showFilters')"
                    >
                        {{ __('Filter') }}
                        @if (count($filterStatuses) > 0)
                            <flux:badge color="blue" size="sm" class="ml-1">{{ count($filterStatuses) }}</flux:badge>
                        @endif
                    </flux:button>
                </flux:tooltip>
                <flux:tooltip content="+ / N">
                    <flux:modal.trigger name="create-epic" data-shortcut="new-epic">
                        <flux:button variant="primary" icon="plus">{{ __('New epic') }}</flux:button>
                    </flux:modal.trigger>
                </flux:tooltip>
            </div>
        </div>

        {{-- Filter panel --}}
        @if ($showFilters)
            <div class="rounded-xl border border-zinc-200 bg-zinc-50 p-4 dark:border-zinc-700 dark:bg-zinc-800/50" data-filter-panel>
                <div class="space-y-1.5">
                    @foreach (EpicStatus::cases() as $s)
                        <label class="flex cursor-pointer items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                wire:model.live="filterStatuses"
                                value="{{ $s->value }}"
                                class="rounded border-zinc-300 text-blue-600 focus:ring-blue-500 dark:border-zinc-600"
                            >
                            <flux:badge color="{{ $s->color() }}" size="sm">{{ $s->label() }}</flux:badge>
                        </label>
                    @endforeach
                </div>
                <div class="mt-3 flex justify-end">
                    <flux:button variant="ghost" size="sm" wire:click="$set('filterStatuses', [])" :disabled="count($filterStatuses) === 0">
                        {{ __('Clear filters') }}
                    </flux:button>
                </div>
            </div>
        @endif

        <div class="space-y-3" data-list="epics" wire:sort="sortEpics" wire:sort:config="{ delay: 200, delayOnTouchOnly: true }" x-on:epic-reorder.window="$wire.sortEpics($event.detail.itemId, $event.detail.position)">
            @forelse ($this->epics as $epic)
                <div
                    wire:key="epic-{{ $epic->id }}"
                    wire:sort:item="{{ $epic->id }}"
                    data-selectable
                    data-href="{{ route('epics.board', $epic) }}"
                    x-data
                    x-on:click="if ($event.target.closest('a, button, input, select, textarea, label, [role=menu], [role=menuitem], [data-no-card-click]') || window.getSelection().toString()) return; Livewire.navigate($el.dataset.href)"
                    class="flex cursor-pointer flex-col rounded-xl border border-zinc-200 bg-white p-4 transition-shadow hover:shadow-sm dark:border-zinc-700 dark:bg-zinc-900"
                >
                    {{-- Line 1: title + buttons --}}
                    <div class="flex items-start justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <flux:dropdown>
                                <button type="button" wire:sort:handle class="block shrink-0 cursor-grab appearance-none border-0 bg-transparent p-0 text-zinc-300 hover:text-zinc-500 dark:hover:text-zinc-400">
                                    <svg class="size-4" fill="currentColor" viewBox="0 0 16 16">
                                        <circle cx="5" cy="4" r="1.5"/><circle cx="11" cy="4" r="1.5"/>
                                        <circle cx="5" cy="8" r="1.5"/><circle cx="11" cy="8" r="1.5"/>
                                        <circle cx="5" cy="12" r="1.5"/><circle cx="11" cy="12" r="1.5"/>
                                    </svg>
                                </button>
                                <flux:menu>
                                    <flux:menu.item icon="chevron-double-up" wire:click="moveEpicToTop('{{ $epic->id }}')">{{ __('Move to top') }}</flux:menu.item>
                                    <flux:menu.item icon="chevron-double-down" wire:click="moveEpicToBottom('{{ $epic->id }}')">{{ __('Move to bottom') }}</flux:menu.item>
                                </flux:menu>
                            </flux:dropdown>
                            <a
                                href="{{ route('epics.board', $epic) }}"
                                wire:navigate
                                class="font-semibold hover:text-blue-600 dark:hover:text-blue-400"
                            >{{ $epic->name }}</a>
                        </div>
                        <div class="flex shrink-0 items-center gap-1">
                            <flux:tooltip content="{{ __('Edit (E)') }}">
                                <flux:button
                                    variant="ghost"
                                    size="sm"
                                    icon="pencil"
                                    data-edit-btn
                                    :href="route('epics.board.edit', $epic)"
                                    wire:navigate
                                />
                            </flux:tooltip>
                            <flux:tooltip :content="__('Save as template')">
                                <flux:button
                                    variant="ghost"
                                    size="sm"
                                    icon="document-duplicate"
                                    wire:click="saveEpicAsTemplate('{{ $epic->id }}')"
                                />
                            </flux:tooltip>
                            <flux:tooltip :content="__('Delete')">
                                <flux:button
                                    variant="ghost"
                                    size="sm"
                                    icon="trash"
                                    wire:click="confirmDeleteEpic('{{ $epic->id }}')"
                                />
                            </flux:tooltip>
                        </div>
                    </div>

                    {{-- Line 2: epic info --}}
                    <div class="mt-2 flex flex-wrap items-center gap-1.5">
                        <flux:badge color="{{ $epic->status->color() }}" size="sm">{{ $epic->status->label() }}</flux:badge>
                        @if ($epic->tdd !== null)
                            <flux:badge color="{{ $epic->tdd ? 'lime' : 'zinc' }}" size="sm">{{ $epic->tdd ? 'TDD' : 'No TDD' }}</flux:badge>
                        @endif
                        @if ($epic->ai_mode)
                            <flux:badge color="purple" size="sm" icon="cpu-chip">AI</flux:badge>
                        @endif
                        @if ($epic->environment)
                            <flux:badge color="zinc" size="sm">{{ $epic->environment }}</flux:badge>
                        @endif
                        <x-assignee-badge :item="$epic" />
                        @if ($this->userTeams->count() > 1)
                            @foreach ($epic->teams->whereIn('id', $this->userTeams->pluck('id')) as $epicTeam)
                                <flux:badge color="zinc" size="sm" icon="users">{{ $epicTeam->name }}</flux:badge>
                            @endforeach
                        @endif
                        <flux:text class="text-sm text-zinc-400">
                            {{ $epic->features_count }} {{ Str::plural('feature', $epic->features_count) }}
                        </flux:text>
                    </div>

                    {{-- Line 3: epic ID (copyable) --}}
                    <div
                        class="mt-1 flex cursor-pointer items-center gap-1 self-start"
                        title="{{ __('Click to copy epic ID') }}"
                        x-data="{ copied: false }"
                        x-on:click.stop="navigator.clipboard.writeText('{{ $epic->id }}'); copied = true; setTimeout(() => copied = false, 1500)"
                    >
                        <flux:icon.key class="size-3 shrink-0 text-zinc-400" />
                        <span class="font-mono text-xs text-zinc-400" x-show="!copied">{{ $epic->id }}</span>
                        <span class="text-xs text-green-500" x-show="copied" x-cloak>{{ __('Copied!') }}</span>
                    </div>

                    {{-- Line 4: repo URL --}}
                    @if ($epic->repository_url)
                        <a
                            href="{{ $epic->repository_url }}"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="mt-1 inline-flex items-center gap-1 break-all text-xs text-zinc-400 hover:text-blue-500 dark:hover:text-blue-400"
                            wire:navigate.prevent
                        >
                            <flux:icon.folder-git-2 class="size-3.5 shrink-0" />
                            {{ $epic->repository_url }}
                        </a>
                    @endif
                </div>
            @empty
                <div class="flex flex-col items-center justify-center rounded-xl border border-dashed border-zinc-200 bg-zinc-50 py-20 dark:border-zinc-700 dark:bg-zinc-900/50">
                    @if (trim($search) !== '')
                        <flux:text class="text-base font-medium text-zinc-500 dark:text-zinc-400">{{ __('No epics match your search') }}</flux:text>
                        <div class="mt-5">
                            <flux:button variant="ghost" size="sm" wire:click="$set('search', '')">{{ __('Clear search') }}</flux:button>
                        </div>
                    @else
                        <flux:text class="text-base font-medium text-zinc-500 dark:text-zinc-400">{{ __('No epics yet') }}</flux:text>
                        <flux:text class="mt-1 text-sm text-zinc-400 dark:text-zinc-500">
                            {{ __('Create your first epic to start organising work.') }}
                        </flux:text>
                        <div class="mt-5">
                            <flux:modal.trigger name="create-epic">
                                <flux:button variant="primary" icon="plus" size="sm">{{ __('New epic') }}</flux:button>
                            </flux:modal.trigger>
                        </div>
                    @endif
                </div>
            @endforelse
        </div>

    {{-- Create Epic Modal --}}
    <flux:modal name="create-epic" :show="$errors->isNotEmpty()" focusable class="md:w-[520px]">
        <form wire:submit="createEpic" class="space-y-5">
            <div class="flex items-start justify-between gap-2">
                <div>
                    <flux:heading size="lg">{{ __('New epic') }}</flux:heading>
                    <flux:subheading>{{ __('An epic is a large body of work broken into features and tasks.') }}</flux:subheading>
                </div>
                <x-template-picker
                    :templates="$this->epicTemplateOptions"
                    select-method="applyEpicTemplate"
                    :trigger-label="__('Use a template')"
                />
            </div>

            <flux:input wire:model="name" :label="__('Name')" autofocus required />
            <flux:textarea wire:model="description" :label="__('Description (optional)')" rows="3" />
            <flux:input wire:model="repositoryUrl" :label="__('Repository URL (optional)')" type="text" placeholder="https://github.com/org/repo or git@github.com:org/repo.git" />

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <flux:select wire:model="tdd" :label="__('TDD')">
                    <flux:select.option value="">{{ __('Inherit') }}</flux:select.option>
                    <flux:select.option value="1">{{ __('Enabled') }}</flux:select.option>
                    <flux:select.option value="0">{{ __('Disabled') }}</flux:select.option>
                </flux:select>
                <flux:select wire:model="environment" :label="__('Environment')">
                    <flux:select.option value="">{{ __('Inherit') }}</flux:select.option>
                    <flux:select.option value="Development">{{ __('Development') }}</flux:select.option>
                    <flux:select.option value="Production">{{ __('Production') }}</flux:select.option>
                    <flux:select.option value="Staging">{{ __('Staging') }}</flux:select.option>
                    <flux:select.option value="Other">{{ __('Other') }}</flux:select.option>
                </flux:select>
            </div>

            @if ($this->userTeams->count() > 1)
                <flux:checkbox.group wire:model="teamIds" :label="__('Teams')">
                    @foreach ($this->userTeams as $userTeam)
                        <flux:checkbox value="{{ $userTeam->id }}" label="{{ $userTeam->name }}" />
                    @endforeach
                </flux:checkbox.group>
                <flux:error name="teamIds" />
            @endif

            <flux:select wire:model="assignedTo" :label="__('Assignee')">
                @foreach ($this->assignableUsers as $assignableUser)
                    <flux:select.option value="{{ $assignableUser->id }}">{{ $assignableUser->name }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:textarea wire:model="aiMode" :label="__('AI mode (optional)')" rows="2" placeholder="{{ __('Describe how AI should behave for this epic...') }}" />

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="filled">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button variant="primary" type="submit">{{ __('Create epic') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Delete Epic Modal --}}
    <flux:modal name="delete-epic" class="w-full sm:min-w-[22rem]">
        <div class="space-y-6">
            <div>
                <flux:heading size="lg">{{ __('Delete epic') }}</flux:heading>
                <flux:text class="mt-2">{{ __('This will permanently delete the epic and all its features and tasks. This action cannot be undone.') }}</flux:text>
            </div>
            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="filled">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button variant="danger" wire:click="deleteEpic">{{ __('Delete') }}</flux:button>
            </div>
        </div>
    </flux:modal>
</div>
