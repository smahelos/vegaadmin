@extends('layouts.frontend')

@section('content')
<h1 class="main_title text-2xl md:text-3xl font-bold text-gray-900 dark:text-white mb-4 leading-tight pt-3">{{ __('received_documents.categories.titles.index') }}</h1>
<p class="mb-6 text-sm text-gray-600 dark:text-gray-400">{{ __('received_documents.categories.hints.index') }}</p>

<livewire:received-document.received-document-categories />
@endsection
