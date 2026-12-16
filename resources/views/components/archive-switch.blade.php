{{-- Switches a Livewire list with showArchived(bool) between its active and archived records; placed right above the list's card --}}
@props([
    'archived',
    'activeLabel',
    'archivedLabel',
])

<x-tabs {{ $attributes }}>
    <x-tab :active="! $archived" wire:click="showArchived(false)">{{ $activeLabel }}</x-tab>
    <x-tab :active="$archived" wire:click="showArchived(true)">{{ $archivedLabel }}</x-tab>
</x-tabs>
