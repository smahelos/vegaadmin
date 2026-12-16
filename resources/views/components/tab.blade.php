@props(['active'])

{{-- One tab of x-tabs: the active tab has the colour of the card below it and joins its top edge --}}
<button type="button" aria-pressed="{{ $active ? 'true' : 'false' }}" {{ $attributes->class([
    'shrink-0 rounded-t-md px-5 py-2.5 text-sm font-semibold transition-colors duration-200',
    'bg-white text-[#490BF4] dark:bg-gray-800 dark:text-white' => $active,
    'bg-indigo-100/60 text-gray-600 hover:bg-white hover:text-gray-900 dark:bg-gray-800/40 dark:text-gray-400 dark:hover:bg-gray-800 dark:hover:text-white cursor-pointer' => ! $active,
]) }}>
    {{ $slot }}
</button>
