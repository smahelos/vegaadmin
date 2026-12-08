@props([
    'options',
    'archive',
])

{{-- Asks which active business becomes the default before the default one is archived; $archive is the wire:click call --}}
<x-form.card class="mb-6" :title="__('businesses.titles.choose_new_default')">
    <p class="mb-4 text-sm text-gray-700 dark:text-gray-300">{{ __('businesses.messages.choose_new_default') }}</p>
    <x-form.select model="newDefault" :label="__('businesses.fields.new_default')"
        :options="$options" />
    <div class="mt-4 flex gap-2">
        <button type="button" wire:click="{{ $archive }}" class="px-4 py-2 bg-gray-600 hover:bg-gray-700 rounded-sm text-white text-sm font-medium">
            {{ __('parties.actions.archive') }}
        </button>
        <button type="button" wire:click="cancelArchive" class="px-4 py-2 bg-gray-200 dark:bg-gray-700 rounded-sm text-gray-700 dark:text-gray-200 text-sm font-medium">
            {{ __('general.actions.cancel') }}
        </button>
    </div>
</x-form.card>
