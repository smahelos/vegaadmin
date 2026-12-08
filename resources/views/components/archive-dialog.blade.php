@props([
    'label',
    'message',
])

{{-- Confirms archiving through the component's archive and cancelArchive actions; the slot adds what archiving needs --}}
<x-dialog :title="$label" close="cancelArchive">
    <p class="text-sm text-gray-600 dark:text-gray-400 whitespace-normal">{{ $message }}</p>
    {{ $slot }}
    <div class="flex justify-end gap-3 pt-2">
        <button type="button" wire:click="cancelArchive"
            class="px-4 py-2 text-gray-600 dark:text-gray-400 border border-gray-300 dark:border-gray-500 rounded-md hover:bg-gray-50 dark:hover:bg-gray-700 cursor-pointer">
            {{ __('general.actions.cancel') }}
        </button>
        <button type="button" wire:click="archive" wire:loading.attr="disabled"
            class="px-4 py-2 bg-orange-600 text-white rounded-md hover:bg-orange-700 cursor-pointer">
            {{ $label }}
        </button>
    </div>
</x-dialog>
