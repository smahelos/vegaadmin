@props([
    'model',
    'label',
    'hint',
    'accept',
    'multiple' => false,
])

{{-- A Livewire file upload: a click opens the file chooser, files dropped on the area upload the same way.
     The input stays focusable (sr-only), so the keyboard reaches it --}}
<label for="{{ $model }}" x-data="{ over: false }"
    x-on:dragover.prevent="over = true" x-on:dragleave.prevent="over = false"
    @if ($multiple)
        x-on:drop.prevent="over = false; $wire.uploadMultiple(@js($model), $event.dataTransfer.files)"
    @else
        x-on:drop.prevent="over = false; $wire.upload(@js($model), $event.dataTransfer.files[0])"
    @endif
    :class="over ? 'border-[#490BF4] bg-indigo-50 dark:bg-gray-800' : 'border-gray-300 bg-gray-50 dark:bg-gray-700 dark:border-gray-600'"
    {{ $attributes->class(['flex flex-col items-center justify-center w-full h-37 border-2 border-dashed rounded-sm cursor-pointer focus-within:ring-2 focus-within:ring-indigo-600 hover:bg-gray-100 dark:hover:bg-gray-800 dark:hover:border-gray-500 transition-colors duration-200']) }}>
    <span class="flex flex-col items-center justify-center p-3 text-center">
        <span class="mb-2 text-lg font-semibold text-[#490BF4] dark:text-gray-200">
            <i class="fas fa-spinner fa-spin mr-1" wire:loading wire:target="{{ $model }}"></i>
            {{ $label }}
        </span>
        <span class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $hint }}</span>
    </span>
    <input id="{{ $model }}" type="file" wire:model="{{ $model }}" accept="{{ $accept }}" @if ($multiple) multiple @endif class="sr-only">
</label>
