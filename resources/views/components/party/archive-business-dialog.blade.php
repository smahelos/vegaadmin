@props([
    'newDefaultOptions',
])

{{-- Archiving the default business while others stay active asks which of them becomes the default --}}
<x-archive-dialog :label="__('parties.actions.archive')" :message="__('businesses.messages.confirm_archive')">
    @if ($newDefaultOptions !== [])
        <p class="text-sm text-gray-600 dark:text-gray-400 whitespace-normal">{{ __('businesses.messages.choose_new_default') }}</p>
        <x-form.select model="newDefault" :label="__('businesses.fields.new_default')" :options="$newDefaultOptions" required />
    @else
        {{-- The chosen new default was archived meanwhile and was the last other active business --}}
        @error('newDefault')
            <p class="text-sm text-red-600">{{ $message }}</p>
        @enderror
    @endif
</x-archive-dialog>
