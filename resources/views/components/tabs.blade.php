{{-- Tabs on the top edge of the card that follows right after them, from its left corner, which they square off;
     each x-tab switches what the card shows --}}
<div {{ $attributes->class(['relative z-10 flex gap-1 overflow-x-auto [&+*]:rounded-tl-none']) }}>
    {{ $slot }}
</div>
