@props([
    'close',
    'label',
    'action' => null,
    'variant' => 'confirm',
])

{{-- The buttons of an x-dialog: Cancel runs $close; the confirming button runs $action, or submits the dialog's form
     without one. The archive variant is orange, delete red, confirm green --}}
<div class="flex justify-end gap-3 pt-2">
    <button type="button" wire:click="{{ $close }}"
        class="px-4 py-2 text-gray-600 dark:text-gray-400 border border-gray-300 dark:border-gray-500 rounded-md hover:bg-gray-200 dark:hover:bg-gray-700 cursor-pointer">
        {{ __('general.actions.cancel') }}
    </button>
    <button type="{{ $action === null ? 'submit' : 'button' }}" @if ($action !== null) wire:click="{{ $action }}" @endif
        wire:loading.attr="disabled" @class([
            'px-4 py-2 text-white rounded-md cursor-pointer',
            'bg-orange-600 hover:bg-orange-700' => $variant === 'archive',
            'bg-red-600 hover:bg-red-700' => $variant === 'delete',
            'bg-emerald-600 hover:bg-emerald-700' => $variant === 'confirm',
        ])>
        {{ $label }}
    </button>
</div>
