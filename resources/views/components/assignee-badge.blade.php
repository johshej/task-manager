@props(['item'])

@if ($item->assigneeLabel())
    <flux:badge color="{{ $item->assigned_ai ? 'purple' : 'zinc' }}" size="sm" :icon="$item->assigned_ai ? 'cpu-chip' : 'user'">{{ $item->assigneeLabel() }}</flux:badge>
@endif
