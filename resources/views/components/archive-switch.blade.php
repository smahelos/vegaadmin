{{-- Switches a Livewire list with showArchived(bool) between its active and archived records --}}
@props([
    'archived',
    'activeLabel',
    'archivedLabel',
])

<div {{ $attributes->class(['flex gap-2']) }}>
    <button type="button" wire:click="showArchived(false)"
        @class([
            'min-h-10 px-4 py-2 rounded-sm text-sm font-semibold transition-colors duration-200',
            'bg-[#490BF4] text-white' => ! $archived,
            'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-200 hover:bg-[#490BF4] hover:text-white hover:cursor-pointer' => $archived,
        ])>
        {{ $activeLabel }}
    </button>
    <button type="button" wire:click="showArchived(true)"
        @class([
            'min-h-10 px-4 py-2 rounded-sm text-sm font-semibold transition-colors duration-200',
            'bg-[#490BF4] text-white' => $archived,
            'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-200 hover:bg-[#490BF4] hover:text-white hover:cursor-pointer' => ! $archived,
        ])>
        {{ $archivedLabel }}
    </button>
</div>
