<?php

use App\Actions\Attachments\StoreAttachment;
use App\Http\Controllers\Api\V1\AttachmentController;
use App\Models\Attachment;
use App\Models\Epic;
use App\Models\Feature;
use App\Models\Task;
use App\Rules\AllowedAttachmentExtension;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

new class extends Component {
    use WithFileUploads;

    /** What the files are attached to: epics, features or tasks (the url segments of the attachments api). */
    #[Locked]
    public string $kind = '';

    #[Locked]
    public string $attachableId = '';

    /** @var array<int, \Livewire\Features\SupportFileUploads\TemporaryUploadedFile> */
    public array $uploads = [];

    public function mount(string $kind, string $attachableId): void
    {
        abort_unless(array_key_exists($kind, AttachmentController::KINDS), 404);

        $this->kind = $kind;
        $this->attachableId = $attachableId;

        $this->attachable();
    }

    /** Every file that is chosen, dropped or pasted is checked and attached at once. */
    public function updatedUploads(): void
    {
        $attachable = $this->attachable();
        $problems = [];

        foreach ($this->uploads as $upload) {
            $validator = Validator::make(
                ['file' => $upload],
                ['file' => ['required', 'file', 'max:'.config('attachments.maximum_kilobytes'), new AllowedAttachmentExtension]],
            );

            if ($validator->fails()) {
                $problems[] = $upload->getClientOriginalName().': '.$validator->errors()->first('file');

                continue;
            }

            app(StoreAttachment::class)($attachable, $upload);
        }

        $this->reset('uploads');
        unset($this->attachments);

        if ($problems !== []) {
            $this->addError('uploads', implode(' ', $problems));
        }
    }

    public function deleteAttachment(string $attachmentId): void
    {
        $this->attachable()->attachments()->findOrFail($attachmentId)->delete();

        unset($this->attachments);
    }

    /** @return Collection<int, Attachment> */
    #[Computed]
    public function attachments(): Collection
    {
        return $this->attachable()->attachments()->get();
    }

    /** An item the user cannot see is not found. */
    private function attachable(): Epic|Feature|Task
    {
        return AttachmentController::KINDS[$this->kind]::findOrFail($this->attachableId);
    }
}; ?>

<section class="space-y-3" data-attachments>
    <div class="flex items-center justify-between">
        <flux:heading size="sm">
            {{ __('Attachments') }}
            @if ($this->attachments->isNotEmpty())
                <span class="font-normal text-zinc-400">({{ $this->attachments->count() }})</span>
            @endif
        </flux:heading>
    </div>

    <div
        x-data="{ dragging: false }"
        tabindex="0"
        data-attachments-drop
        class="rounded-lg border border-dashed border-zinc-300 px-4 py-3 text-center text-sm text-zinc-500 outline-none transition-colors focus:border-blue-400 dark:border-zinc-600 dark:text-zinc-400"
        x-bind:class="dragging ? 'border-blue-400 bg-blue-50 dark:bg-blue-950/20' : ''"
        x-on:dragover.prevent="dragging = true"
        x-on:dragleave.prevent="dragging = false"
        x-on:drop.prevent="dragging = false; $wire.$uploadMultiple('uploads', Array.from($event.dataTransfer.files))"
        x-on:paste="const files = Array.from($event.clipboardData?.files ?? []); if (files.length) { $event.preventDefault(); $wire.$uploadMultiple('uploads', files); }"
    >
        <label class="cursor-pointer">
            <input type="file" multiple class="sr-only" wire:model="uploads">
            <span class="underline decoration-dotted">{{ __('Choose files') }}</span>
        </label>
        {{ __('or drop them here. Click here and paste to attach a screenshot.') }}

        <div wire:loading wire:target="uploads" class="mt-1 text-xs text-zinc-400">{{ __('Uploading...') }}</div>
    </div>

    @error('uploads')
        <flux:text class="text-sm text-red-500">{{ $message }}</flux:text>
    @enderror

    @foreach ($this->attachments as $attachment)
        <div wire:key="attachment-{{ $attachment->id }}" class="flex items-center gap-3 rounded-lg border border-zinc-200 px-3 py-2 dark:border-zinc-700">
            @if ($attachment->isImage() && $attachment->isViewableInBrowser())
                <a href="{{ route('attachments.show', $attachment) }}" target="_blank" class="shrink-0">
                    <img src="{{ route('attachments.show', $attachment) }}" alt="" loading="lazy" class="size-12 rounded object-cover">
                </a>
            @else
                <flux:icon.paper-clip class="size-6 shrink-0 text-zinc-400" />
            @endif

            <div class="min-w-0 flex-1">
                <a
                    href="{{ route('attachments.show', $attachment) }}"
                    target="_blank"
                    class="block truncate text-sm font-medium hover:underline"
                >{{ $attachment->name }}</a>
                <flux:text class="text-xs text-zinc-400">
                    {{ Illuminate\Support\Number::fileSize($attachment->size) }}
                    @if ($attachment->uploaded_by_name)
                        &middot; {{ $attachment->uploaded_by_name }}
                    @endif
                    &middot; {{ $attachment->created_at->diffForHumans() }}
                </flux:text>
            </div>

            <flux:tooltip :content="__('Download')">
                <flux:button size="sm" variant="ghost" icon="arrow-down-tray" :href="route('attachments.show', [$attachment, 'download' => 1])" />
            </flux:tooltip>
            <flux:tooltip :content="__('Delete')">
                <flux:button
                    size="sm"
                    variant="ghost"
                    icon="trash"
                    type="button"
                    wire:click="deleteAttachment('{{ $attachment->id }}')"
                    wire:confirm="{{ __('Delete this attachment?') }}"
                />
            </flux:tooltip>
        </div>
    @endforeach
</section>
