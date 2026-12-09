@props([
    'title',
    'close',
])

{{-- A modal dialog of a Livewire component, rendered while the component keeps it open; $close is the closing action.
     The panel holds the focus while open and returns it to the opening button when the component removes the dialog --}}
<div x-data x-on:keydown.escape.window="$wire.call(@js($close))" class="fixed inset-0 z-50 overflow-y-auto" role="dialog"
    aria-modal="true" aria-labelledby="dialog-title">
    <div class="flex items-center justify-center min-h-screen p-4">
        <div class="fixed inset-0 bg-black/50" wire:click="{{ $close }}" aria-hidden="true"></div>
        <div x-trap.inert.noscroll="true" class="relative bg-white dark:bg-gray-800 rounded-lg shadow-xl w-full max-w-lg p-6 space-y-4 text-left">
            <h3 id="dialog-title" class="text-lg font-semibold text-gray-900 dark:text-white">{{ $title }}</h3>
            {{ $slot }}
        </div>
    </div>
</div>
