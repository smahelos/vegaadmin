@use('App\Application\ReceivedDocument\Commands\DeleteReceivedDocument')
@use('App\Application\ReceivedDocument\Commands\UpdateReceivedDocument')
<div>
    <div class="mb-6 flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <h1 class="main_title text-2xl md:text-3xl font-bold text-gray-900 dark:text-white leading-tight pt-3">
            <span class="text-base font-medium">{{ __($presenter->typeKey($document)) }}</span>
            {{ $document->parties->supplier->name }}
            @if ($taxDocument !== null)
                <span class="text-base font-medium">{{ $taxDocument->number }}</span>
            @endif
        </h1>
        <div class="flex flex-wrap items-center gap-2 md:gap-4">
            <x-back-button />
            <x-icon-button icon="fa-list" :label="__('received_documents.actions.back_to_list')"
                :href="route('frontend.received-documents.index', ['locale' => $locale])" />
            @allowed(UpdateReceivedDocument::class)
                <x-icon-button icon="fa-pencil-alt" tone="pink" :label="__('general.actions.edit')"
                    :href="route('frontend.received-documents.edit', ['locale' => $locale, 'document' => $document->id->value])" />
            @endallowed
            @allowed(DeleteReceivedDocument::class)
                <x-icon-button icon="fa-trash-alt" tone="red" :label="__('general.actions.delete')" wire:click="askDelete" />
            @endallowed
        </div>
    </div>

    <x-detail.card class="mb-8" :title="__('received_documents.sections.document')">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            @if ($taxDocument !== null)
                <x-detail.item :label="__('received_documents.fields.number')">{{ $taxDocument->number }}</x-detail.item>
                <x-detail.item :label="__('received_documents.fields.issue_date')">{{ $presenter->date($taxDocument->issueDate, $locale) }}</x-detail.item>
                <x-detail.item :label="__('received_documents.fields.tax_point_date')">{{ $presenter->date($taxDocument->taxPointDate, $locale) }}</x-detail.item>
                @if ($taxDocument->receivedDate !== null)
                    <x-detail.item :label="__('received_documents.fields.received_date')">{{ $presenter->date($taxDocument->receivedDate, $locale) }}</x-detail.item>
                @endif
                @if ($document->dueDate() !== null)
                    <x-detail.item :label="__('received_documents.fields.due_date')">{{ $presenter->date($document->dueDate(), $locale) }}</x-detail.item>
                @endif
                <x-detail.item accent="border-purple-500" :label="__('received_documents.fields.is_supplier_vat_payer')">
                    {{ $taxDocument->supplierVatPayer ? __('general.yes') : __('general.no') }}
                </x-detail.item>
                <x-detail.item accent="border-purple-500" :label="__('received_documents.fields.is_customer_vat_payer')">
                    {{ $taxDocument->customerVatPayer ? __('general.yes') : __('general.no') }}
                </x-detail.item>
            @else
                <x-detail.item :label="__('received_documents.fields.expense_date')">{{ $presenter->date($document->date(), $locale) }}</x-detail.item>
            @endif
            <x-detail.item accent="border-gray-300" :label="__('received_documents.fields.reference')">{{ $document->reference }}</x-detail.item>
            <x-detail.item accent="border-blue-500" :label="__('received_documents.fields.total')">{{ $presenter->amount($document->total(), $locale) }}</x-detail.item>
        </div>
        @if ($document->note !== null)
            <x-detail.item class="mt-4" accent="border-gray-300" :label="__('received_documents.fields.note')">{{ $document->note }}</x-detail.item>
        @endif
    </x-detail.card>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-8 mb-8">
        <x-detail.card :title="__($presenter->supplierKey($document))">
            <x-party.document-profile :party="$document->parties->supplier" :countries="$countries" />
            @if ($document->parties->account !== null)
                <div class="mt-4">
                    <x-party.account-profile :account="$document->parties->account" />
                </div>
            @endif
        </x-detail.card>
        <x-detail.card :title="__('received_documents.fields.customer')">
            <x-party.document-profile :party="$document->parties->customer" :countries="$countries" />
        </x-detail.card>
    </div>

    @if ($taxDocument !== null && $taxDocument->vatLines !== [])
        <x-detail.card class="mb-8" :title="__('received_documents.fields.vat_lines')">
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead>
                        <tr class="text-left text-gray-600 dark:text-gray-400 border-b border-gray-200 dark:border-gray-700">
                            <th class="py-2 pr-4">{{ __('received_documents.vat_lines.fields.rate') }}</th>
                            <th class="py-2 pr-4 text-right">{{ __('received_documents.vat_lines.fields.base') }}</th>
                            <th class="py-2 pr-4 text-right">{{ __('received_documents.vat_lines.fields.vat') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 dark:divide-gray-700 text-gray-900 dark:text-white">
                        @foreach ($taxDocument->vatLines as $vatLine)
                            <tr>
                                <td class="py-2 pr-4">{{ $presenter->rate($vatLine->rate, $locale) }} %</td>
                                <td class="py-2 pr-4 text-right">{{ $presenter->amount($vatLine->base, $locale) }}</td>
                                <td class="py-2 pr-4 text-right">{{ $presenter->amount($vatLine->vat, $locale) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-detail.card>
    @endif

    <x-detail.card class="mb-8" :title="__('received_documents.fields.lines')">
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead>
                    <tr class="text-left text-gray-600 dark:text-gray-400 border-b border-gray-200 dark:border-gray-700">
                        <th class="py-2 pr-4">{{ __('received_documents.lines.fields.description') }}</th>
                        <th class="py-2 pr-4">{{ __('received_documents.lines.fields.category') }}</th>
                        <th class="py-2 pr-4">{{ __('received_documents.lines.fields.small_asset') }}</th>
                        @if ($taxDocument !== null && $taxDocument->vatLines !== [])
                            <th class="py-2 pr-4">{{ __('received_documents.lines.fields.rate') }}</th>
                        @endif
                        <th class="py-2 pr-4 text-right">{{ __('received_documents.lines.fields.amount') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200 dark:divide-gray-700 text-gray-900 dark:text-white">
                    @foreach ($document->lines() as $line)
                        <tr>
                            <td class="py-2 pr-4">{{ $line->description }}</td>
                            <td class="py-2 pr-4">{{ $detail->categoryName($line) }}</td>
                            <td class="py-2 pr-4">{{ $line->smallAsset ? __('general.yes') : __('general.no') }}</td>
                            @if ($line->rate !== null)
                                <td class="py-2 pr-4">{{ $presenter->rate($line->rate, $locale) }} %</td>
                            @endif
                            <td class="py-2 pr-4 text-right">{{ $presenter->amount($line->amount, $locale) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-detail.card>

    <x-detail.card class="mb-8" :title="__('received_documents.fields.attachments')">
        @if ($document->attachments === [])
            <p class="text-gray-600 dark:text-gray-400">{{ __('received_documents.messages.no_attachments') }}</p>
        @else
            <ul class="space-y-2">
                @foreach ($document->attachments as $attachment)
                    <li>
                        <a href="{{ route('frontend.received-documents.attachments.download', ['locale' => $locale, 'document' => $document->id->value, 'attachment' => basename($attachment)]) }}"
                            class="text-indigo-600 dark:text-indigo-400 hover:underline">
                            <i class="fas fa-paperclip mr-1"></i>{{ __('received_documents.actions.download_attachment', ['number' => $loop->iteration]) }}
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-detail.card>

    @if ($deleting)
        <x-dialog :title="__('received_documents.titles.delete')" :description="__('received_documents.messages.confirm_delete')" close="cancelDelete">
            <x-dialog-actions close="cancelDelete" :label="__('general.actions.delete')" action="delete" variant="delete" />
        </x-dialog>
    @endif
</div>
