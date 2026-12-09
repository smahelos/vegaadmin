@props([
    'label',
    'message',
])

{{-- Confirms archiving through the component's archive and cancelArchive actions; the slot adds what archiving needs --}}
<x-dialog :title="$label" :description="$message" close="cancelArchive">
    {{ $slot }}
    <x-dialog-actions close="cancelArchive" :label="$label" action="archive" variant="archive" />
</x-dialog>
