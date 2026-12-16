{{--
    Relationship table column (Billex implementation): the related records of a "many" relation as a table.
    Options: columns ([attribute => label], a dotted attribute reads a relation), raw (attributes rendered as HTML, e.g. accessors returning markup),
    formatters ([attribute => closure(record, entry): string] for values shown in the user's locale, such as amounts).
    Boolean values are shown as yes/no.
--}}
@php
    $related = data_get($entry, $column['entity'] ?? $column['name']) ?? collect();
    $raw = $column['raw'] ?? [];
    $formatters = $column['formatters'] ?? [];
@endphp

@if ($related->isEmpty())
    <span>{{ $column['default'] ?? '-' }}</span>
@else
    <table class="table table-sm table-striped mb-0">
        <thead>
            <tr>
                @foreach ($column['columns'] as $label)
                    <th>{{ $label }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($related as $record)
                <tr>
                    @foreach (array_keys($column['columns']) as $attribute)
                        @php $value = data_get($record, $attribute); @endphp
                        <td>
                            @if (isset($formatters[$attribute]))
                                {{ $formatters[$attribute]($record, $entry) }}
                            @elseif (is_bool($value))
                                {{ $value ? __('general.yes') : __('general.no') }}
                            @elseif (in_array($attribute, $raw, true))
                                {!! $value !!}
                            @else
                                {{ $value }}
                            @endif
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
@endif
