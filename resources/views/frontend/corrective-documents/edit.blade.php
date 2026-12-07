@extends('layouts.frontend')

@section('content')
<div class="mb-6 flex justify-between items-center">
    <h1 class="main_title text-2xl md:text-3xl font-bold text-gray-900 dark:text-white mb-4 leading-tight pt-3">{{ __('corrective_documents.titles.edit') }}</h1>
    <div class="flex flex-wrap items-center gap-2 md:gap-4">
        <x-back-button />
    </div>
</div>

<livewire:invoice.corrective-document-form :document-id="$documentId" />
@endsection
