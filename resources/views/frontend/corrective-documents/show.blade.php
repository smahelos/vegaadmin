@use('App\Application\Invoice\Commands\DeleteCorrectiveDocument')
@use('App\Application\Invoice\Commands\IssueCorrectiveDocument')
@use('App\Application\Invoice\Commands\UpdateCorrectiveDocument')
@extends('layouts.frontend')

@section('content')
<div class="flex flex-wrap justify-between items-center gap-4 mb-6">
    <h1 class="main_title text-2xl md:text-3xl font-bold text-gray-900 dark:text-white mb-4 leading-tight pt-3">
        @if($document->issue)
        {{ __('corrective_documents.titles.document_number', ['number' => $document->issue->number->value]) }}
        @else
        {{ __('corrective_documents.titles.draft') }}
        @endif
    </h1>
    <div class="flex flex-wrap items-center gap-2 md:gap-4">
        <x-back-button />
        @if(!$document->issue)
        @allowed(IssueCorrectiveDocument::class)
        <livewire:invoice.issue-corrective-document-dialog :document-id="$document->id->value" />
        @endallowed
        @allowed(UpdateCorrectiveDocument::class)
        <a href="{{ route('frontend.corrective-documents.edit', ['locale' => App::getLocale(), 'document' => $document->id->value]) }}"
            title="{{ __('corrective_documents.actions.edit') }}" aria-label="{{ __('corrective_documents.actions.edit') }}"
            class="px-4 py-2 inline-block bg-pink-300 dark:bg-pink-500 hover:bg-pink-500 dark:hover:bg-pink-800 rounded-sm text-gray-700 dark:text-gray-200 hover:text-white text-sm font-medium transition-colors">
            <i class="fas fa-pencil-alt"></i>
        </a>
        @endallowed
        @allowed(DeleteCorrectiveDocument::class)
        <form method="POST" class="inline-block"
            action="{{ route('frontend.corrective-documents.destroy', ['locale' => App::getLocale(), 'document' => $document->id->value]) }}"
            onsubmit="return confirm(@js(__('corrective_documents.messages.confirm_delete')))">
            @csrf
            @method('DELETE')
            <button type="submit" title="{{ __('corrective_documents.actions.delete') }}" aria-label="{{ __('corrective_documents.actions.delete') }}"
                class="px-4 py-2 inline-block bg-red-300 dark:bg-red-700 hover:bg-red-500 dark:hover:bg-red-800 rounded-sm text-gray-700 dark:text-gray-200 hover:text-white text-sm font-medium cursor-pointer transition-colors">
                <i class="fas fa-trash-alt"></i>
            </button>
        </form>
        @endallowed
        @endif
        <a href="{{ route('frontend.corrective-documents.download', ['locale' => App::getLocale(), 'document' => $document->id->value]) }}"
            title="{{ __('invoices.actions.download_pdf') }}" aria-label="{{ __('invoices.actions.download_pdf') }}"
            class="px-4 py-2 inline-block bg-red-200 dark:bg-red-500 hover:bg-red-400 dark:hover:bg-red-600 rounded-sm text-sm text-gray-700 dark:text-gray-200 hover:text-white font-medium transition-colors">
            <i class="fas fa-download"></i>
        </a>
    </div>
</div>

@if($document->issue)
<div class="mb-6 rounded-sm border border-blue-200 bg-blue-50 p-4 text-sm text-blue-800 dark:border-blue-800 dark:bg-blue-900/30 dark:text-blue-200" role="note">
    {{ __('corrective_documents.messages.issued_note') }}
</div>
@endif

<div class="space-y-6 mb-10">
    <x-detail.card :title="$document->vatPayer ? __('corrective_documents.titles.tax_document') : __('corrective_documents.titles.document')">
        <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-6 gap-4">
            <x-detail.item accent="border-indigo-500" :label="__('corrective_documents.fields.invoice')">
                <a href="{{ route('frontend.invoice.show', ['locale' => App::getLocale(), 'id' => $document->invoiceId->value]) }}"
                    class="text-indigo-600 dark:text-indigo-400 hover:underline">{{ $document->invoiceNumber->value }}</a>
            </x-detail.item>
            <x-detail.item accent="border-blue-300" :label="__('corrective_documents.fields.invoice_issue_date')">
                {{ $presenter->date($document->invoiceIssueDate, App::getLocale()) }}
            </x-detail.item>
            @if($document->issue)
            <x-detail.item accent="border-blue-500" :label="__('corrective_documents.fields.issue_date')">
                {{ $presenter->date($document->issue->date, App::getLocale()) }}
            </x-detail.item>
            <x-detail.item accent="border-blue-300" :label="__('corrective_documents.fields.correction_date')">
                {{ $presenter->date($document->issue->taxPointDate, App::getLocale()) }}
            </x-detail.item>
            @endif
            <x-detail.item accent="border-green-500" :label="__('corrective_documents.fields.difference')">
                {{ $presenter->money($document->totalAmount, App::getLocale()) }}
            </x-detail.item>
        </div>
        <x-detail.item class="mt-4" accent="border-gray-300" :label="__('corrective_documents.fields.reason')">{{ $document->reason }}</x-detail.item>
    </x-detail.card>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
        <x-detail.card :title="__('corrective_documents.sections.supplier')">
            <x-party.document-profile :party="$document->parties->supplier" :countries="$countries" />
        </x-detail.card>
        <x-detail.card :title="__('corrective_documents.sections.customer')">
            <x-party.document-profile :party="$document->parties->customer" :countries="$countries" />
        </x-detail.card>
    </div>

    <x-detail.card :title="__('corrective_documents.sections.lines')">
        @if($document->lines === [])
        <p class="text-gray-600 dark:text-gray-400">{{ __('corrective_documents.messages.no_lines') }}</p>
        @else
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead>
                    <tr class="text-left text-gray-600 dark:text-gray-400 border-b border-gray-200 dark:border-gray-700">
                        <th class="py-2 pr-4">{{ __('corrective_documents.fields.item_name') }}</th>
                        <th class="py-2 pr-4 text-right">{{ __('corrective_documents.fields.item_quantity') }}</th>
                        <th class="py-2 pr-4 text-right">{{ __('corrective_documents.fields.item_price') }}</th>
                        @if($document->vatPayer)
                        <th class="py-2 pr-4 text-right">{{ __('invoices.vat_lines.fields.rate') }}</th>
                        @endif
                        <th class="py-2 text-right">{{ $document->vatPayer ? __('corrective_documents.fields.item_base') : __('corrective_documents.fields.total') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($document->lines as $line)
                    <tr class="border-b border-gray-100 dark:border-gray-700 text-gray-900 dark:text-white">
                        <td class="py-2 pr-4">{{ $line->line->name }}</td>
                        <td class="py-2 pr-4 text-right whitespace-nowrap">{{ $presenter->number($line->line->quantity, App::getLocale()) }} {{ __('invoices.units.' . $line->line->unit->value) }}</td>
                        <td class="py-2 pr-4 text-right whitespace-nowrap">{{ $presenter->money($line->line->price, App::getLocale()) }}</td>
                        @if($document->vatPayer)
                        <td class="py-2 pr-4 text-right">{{ $presenter->number($line->line->taxRate, App::getLocale()) }}%</td>
                        @endif
                        <td class="py-2 text-right whitespace-nowrap">{{ $presenter->money($line->line->base(), App::getLocale()) }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif
        @if($document->vatPayer)
        <table class="mt-6 ml-auto text-sm text-gray-900 dark:text-white">
            <caption class="pb-2 text-left font-medium">{{ __('corrective_documents.titles.vat_differences') }}</caption>
            <thead>
                <tr class="text-gray-600 dark:text-gray-400">
                    <th scope="col" class="py-1 pr-4 text-left font-medium">{{ __('invoices.vat_lines.fields.rate') }}</th>
                    <th scope="col" class="py-1 pl-4 text-right font-medium">{{ __('invoices.vat_lines.fields.base') }}</th>
                    <th scope="col" class="py-1 pl-4 text-right font-medium">{{ __('invoices.vat_lines.fields.vat') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach($document->totals->vatLines as $vatLine)
                <tr>
                    <td class="py-1 pr-4">{{ $presenter->number($vatLine->rate, App::getLocale()) }}%</td>
                    <td class="py-1 pl-4 text-right">{{ $presenter->money($vatLine->base, App::getLocale()) }}</td>
                    <td class="py-1 pl-4 text-right">{{ $presenter->money($vatLine->vat, App::getLocale()) }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
        @endif
    </x-detail.card>
</div>
@endsection
