<div>
<x-tabs>
    <x-tab :active="$type === ''" wire:click="$set('type', '')">{{ __('received_documents.filters.all_types') }}</x-tab>
    @foreach ($types as $documentType)
        <x-tab :active="$type === $documentType->value" wire:click="$set('type', '{{ $documentType->value }}')">
            {{ __('received_documents.types.' . $documentType->value) }}
        </x-tab>
    @endforeach
</x-tabs>
<x-form.card class="mb-8">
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
