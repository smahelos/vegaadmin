{{--
    Attachments column (Billex implementation): each stored file as a link to the download route named by
    `download_route`, which takes the record id and the file name. The files are on a private disk.
--}}
@php
    $paths = is_array($entry->{$column['name']}) ? $entry->{$column['name']} : [];
@endphp
@forelse ($paths as $path)
    <a href="{{ route($column['download_route'], [$entry->id, basename($path)]) }}">{{ basename($path) }}</a>@if (!$loop->last)<br>@endif
@empty
    -
@endforelse
