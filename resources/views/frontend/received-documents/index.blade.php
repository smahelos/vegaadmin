@extends('layouts.frontend')

@section('content')
<div class="flex justify-between items-center mb-6">
    <h1 class="main_title text-2xl md:text-3xl font-bold text-gray-900 dark:text-white mb-4 leading-tight pt-3">{{ __('received_documents.titles.index') }}</h1>
</div>

<livewire:received-document.received-document-list />
@endsection
