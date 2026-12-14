@props([
    'icon',
    'label',
    'tone',
    'href' => null,
    'type' => 'button',
])

{{-- An icon action in a list row; a link with href, otherwise a button for wire:click (type submit inside a form) --}}
<{{ $href ? 'a' : 'button' }} @if ($href) href="{{ $href }}" @else type="{{ $type }}" @endif
    title="{{ $label }}" aria-label="{{ $label }}" {{ $attributes->class([
        'ml-3 cursor-pointer',
        'text-indigo-500 hover:text-gray-600' => $tone === 'indigo',
        'text-yellow-400 hover:text-gray-600' => $tone === 'yellow',
        'text-emerald-600 hover:text-gray-600' => $tone === 'emerald',
        'text-orange-600 hover:text-gray-600' => $tone === 'orange',
        'text-fuchsia-600 hover:text-gray-600' => $tone === 'fuchsia',
    ]) }}>
    <i class="fas {{ $icon }}"></i>
</{{ $href ? 'a' : 'button' }}>
