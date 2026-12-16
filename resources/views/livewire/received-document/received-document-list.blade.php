<div>
<x-form.card class="mb-8">
    <div>
        <label for="received-document-type" class="block text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('received_documents.fields.type') }}</label>
        <div class="mb-4 mt-1 flex gap-2">
            <select id="received-document-type" wire:model.live="type" class="form-select block w-full md:w-72 rounded-sm border-blue-100 dark:border-gray-600 focus:border-indigo-600 focus:ring-indigo-600 text-base py-2 bg-blue-50 dark:bg-gray-700 dark:text-gray-200 enabled:cursor-pointer">
                <option value="">{{ __('received_documents.filters.all_types') }}</option>
                @foreach ($types as $documentType)
                    <option value="{{ $documentType->value }}">{{ __('received_documents.types.' . $documentType->value) }}</option>
                @endforeach
            </select>
            @if ($type !== '')
                <x-icon-button icon="fa-filter-circle-xmark" :label="__('received_documents.filters.reset')"
                    wire:click="resetFilters" tone="red" class="shrink-0" />
            @endif
        </div>
    </div>

    @if ($documents->total() > 0)
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
            <thead>
                <tr>
                    <x-sort-header key="date" :label="__('received_documents.fields.date')" :order-by="$orderBy" :order-asc="$orderAsc" />
                    <x-sort-header key="supplier" :label="__('received_documents.fields.supplier')" :order-by="$orderBy" :order-asc="$orderAsc" />
                    <th scope="col" class="px-6 py-3 text-left text-xs font-semibold text-[#490BF4] dark:text-indigo-400 uppercase tracking-wider hidden md:table-cell">{{ __('received_documents.fields.type') }}</th>
                    <th scope="col" class="px-6 py-3 text-left text-xs font-semibold text-[#490BF4] dark:text-indigo-400 uppercase tracking-wider hidden md:table-cell">{{ __('received_documents.fields.number') }}</th>
                    <th scope="col" class="px-6 py-3 text-right text-xs font-semibold text-[#490BF4] dark:text-indigo-400 uppercase tracking-wider">{{ __('received_documents.fields.total') }}</th>
                    <th scope="col" class="px-6 py-3 text-right text-xs font-bold text-green-600 uppercase tracking-wider">{{ __('general.actions.actions') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                @foreach ($documents as $document)
                <tr wire:key="received-document-{{ $document->id->value }}">
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400">{{ $presenter->date($document->date(), App::getLocale()) }}</td>
                    <td class="px-6 py-4 text-sm font-medium text-gray-900 dark:text-white">
                        <x-list-link href="{{ route('frontend.received-documents.show', ['locale' => App::getLocale(), 'document' => $document->id->value]) }}"
                            title="{{ __('general.actions.view') }}">
                            {{ $document->parties->supplier->name }}
                        </x-list-link>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400 hidden md:table-cell">{{ __($presenter->typeKey($document)) }}</td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400 hidden md:table-cell">{{ $document->number() ?? '—' }}</td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-right text-gray-900 dark:text-white">{{ $presenter->amount($document->total(), App::getLocale()) }}</td>
                    <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                        <x-row-action icon="fa-eye" tone="indigo" :label="__('general.actions.view')"
                            :href="route('frontend.received-documents.show', ['locale' => App::getLocale(), 'document' => $document->id->value])" />
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="mt-4">
        {{ $documents->links() }}
    </div>
    @else
    <div class="text-center py-10">
        <div class="text-gray-400 mb-3">
            <i class="fas fa-receipt fa-3x"></i>
        </div>
        <h3 class="text-lg font-medium text-gray-900 dark:text-gray-200 mb-2">{{ $type !== '' ? __('general.empty.no_results') : __('received_documents.titles.empty') }}</h3>
    </div>
    @endif
</x-form.card>
</div>
