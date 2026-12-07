{{-- What a corrective document prints beyond an invoice: the corrected invoice and the reason (§ 45 odst. 1 ZDPH) --}}
<div class="section clearfix">
    <div class="section-title">{{ __('corrective_documents.sections.corrected_invoice') }}</div>
    <div class="info-row">
        <span class="info-label">{{ __('corrective_documents.fields.invoice_number') }}:</span>
        <span class="info-value">{{ $correction->invoiceNumber }}</span>
    </div>
    <div class="info-row">
        <span class="info-label">{{ __('corrective_documents.fields.invoice_issue_date') }}:</span>
        <span class="info-value">{{ $correctionInvoiceDateFormatted }}</span>
    </div>
    <div class="info-row">
        <span class="info-label">{{ __('corrective_documents.fields.reason') }}:</span>
        <span class="info-value">{{ $correction->reason }}</span>
    </div>
</div>
