@props([
    'filled',
    'group' => null,
    'invalid' => false,
    'empty' => null,
])

{{-- What a group of party fields holds, with the button opening its dialog (SelectsDocumentParties::editParty);
     without a group it only shows a record edited elsewhere --}}
<div {{ $attributes->class([
    'flex items-start justify-between gap-4 rounded-sm border p-4 text-sm text-gray-700 dark:text-gray-300',
    'border-red-300 dark:border-red-700' => $invalid,
    'border-blue-100 dark:border-gray-600' => ! $invalid,
]) }}>
    <div class="space-y-1">
        @if ($filled)
            {{ $slot }}
        @else
            <p class="text-gray-500 dark:text-gray-400">{{ $empty ?? __('parties.messages.document_party_empty') }}</p>
        @endif
        @if ($invalid)
            <p class="text-red-600">{{ __('parties.messages.document_party_invalid') }}</p>
        @endif
    </div>
    @if ($group)
        <button type="button" wire:click="editParty('{{ $group }}')"
            class="shrink-0 px-4 py-2 text-sm border border-gray-300 dark:border-gray-500 rounded-md text-gray-700 dark:text-gray-200 hover:bg-gray-200 dark:hover:bg-gray-700 cursor-pointer">
            <i @class(['fas mr-1', 'fa-pen' => $filled, 'fa-plus' => ! $filled])></i>{{ $filled ? __('general.actions.edit') : __('parties.actions.fill_in') }}
        </button>
    @endif
</div>
