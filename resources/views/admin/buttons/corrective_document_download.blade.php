@use('App\Application\Invoice\Queries\GetIssuedCorrectiveDocumentPdf')
{{-- Only an issued corrective document has a stored PDF (D-050) --}}
@if ($entry->issued_at !== null)
    @allowed(GetIssuedCorrectiveDocumentPdf::class)
        <a href="{{ route('admin.corrective-documents.download', ['id' => $entry->getKey()]) }}" class="btn btn-sm btn-link">
            <i class="la la-file-pdf"></i> {{ __('invoices.actions.download_pdf') }}
        </a>
    @endallowed
@endif
