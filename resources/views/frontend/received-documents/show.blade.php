@extends('layouts.frontend')

@section('content')
<livewire:received-document.received-document-detail :document-id="$documentId" />
@endsection
