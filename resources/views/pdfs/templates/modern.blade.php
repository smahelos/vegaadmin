<!DOCTYPE html>
<html lang="{{ $locale ?? App::getLocale() }}">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@if($invoice->draft){{ __('invoices.titles.draft_preview') }}@else{{ __($documentTitle) }} {{ $invoice->number }}@endif</title>
    <style>
        @page {
            margin: 20mm 15mm;
        }

        body {
            font-family: DejaVu Sans, Arial, sans-serif;
            font-size: 11px;
            line-height: 1.4;
            color: #1a1a1a;
            margin: 0;
            padding: 0;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        }

        .container {
            background: white;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
        }

        .header {
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 1px solid #5c5e60;
        }

        .header-logo-container {
            max-height: 40px;
            float: left;
            text-align: right;
            width: 30%;
            object-fit: contain;
        }

        .header-logo {
            max-height: 60px;
            max-width: 140px;
            object-fit: contain;
            border-radius: 8px;
            background: rgba(255, 255, 255, 0.1);
            padding: 5px;
        }

        .header-content {
            float: left;
            text-align: left;
            width: 70%;
        }

        .invoice-title {
            font-size: 20px;
            font-weight: bold;
            margin-bottom: 0px;
            text-transform: uppercase;
            letter-spacing: 2px;
        }

        .invoice-number {
            font-size: 12px;
            margin-bottom: 0;
            color: #4975b7;
        }

        .section {
            margin-bottom: 15px;
            background: linear-gradient(145deg, #f8fafc, #e2e8f0);
            padding: 5px 10px 10px 10px;
            border-radius: 8px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.05);
            border: 2px solid #667eea;
        }

        .section-red {
            border: 2px solid #d34356;
        }

        .section-title {
            font-size: 14px;
            font-weight: bold;
            color: #667eea;
            margin-bottom: 5px;
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        .section-red .section-title {
            color: #d34356;
        }

        .parties {
            display: flex;
            margin-bottom: 15px;
            justify-content: space-between;
        }

        .supplier-info {
            width: calc(99% - 24px);
            /* Adjusted width to fit within the container */
            background: linear-gradient(145deg, #ffffff, #f1f5f9);
            border: 2px solid #10b981;
            padding: 5px 10px 10px 10px;
            border-radius: 8px;
            margin-right: 1%;
            box-shadow: 0 8px 25px rgba(16, 185, 129, 0.1);
        }

        .customer-info {
            width: calc(99% - 24px);
            /* Adjusted width to fit within the container */
            background: linear-gradient(145deg, #ffffff, #f1f5f9);
            border: 2px solid #f59e0b;
            padding: 5px 10px 10px 10px;
            border-radius: 8px;
            margin-left: 1%;
            box-shadow: 0 8px 25px rgba(245, 158, 11, 0.1);
        }

        .supplier-info h3,
        .customer-info h3 {
            margin-top: 0;
            margin-bottom: 5px;
            font-size: 14px;
            text-transform: uppercase;
            letter-spacing: 1px;
            color: #1a1a1a;
        }

        .supplier-info h3 {
            color: #10b981;
        }

        .customer-info h3 {
            color: #f59e0b;
        }

        .supplier-info p,
        .customer-info p {
            margin: 3px 0;
            line-height: 1.3;
        }

        .row {
            display: flex;
            margin-bottom: 8px;
        }

        .col {
            flex: 1;
        }

        .col-left {
            width: 48%;
            float: left;
        }

        .col-right {
            width: 48%;
            float: right;
        }

        .clearfix:after {
            content: "";
            display: table;
            clear: both;
        }

        .info-row {
            margin-bottom: 2px;
            line-height: 1.4;
            display: flex;
            justify-content: space-between;
        }

        .info-label {
            font-weight: bold;
            color: #64748b;
            min-width: 150px;
        }

        .info-value {
            font-weight: bold;
            color: #1a1a1a;
            text-align: right;
        }

        .payment-info {
            border: 2px solid #3b82f6;
            padding: 5px 10px 10px 10px;
            background: #dbeafe;
            border-radius: 8px;
        }

        .payment-info-title {
            font-weight: bold;
            margin-bottom: 5px;
            color: #1e40af;
            font-size: 14px;
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        .qr-code {
            text-align: left;
            background: #f1f5f9;
            padding: 5px 10px 10px 10px;
            border-radius: 8px;
            border: 2px solid #dbeafe;
        }

        .qr-code h3 {
            margin-top: 0;
            color: #1e40af;
            font-size: 14px;
            text-transform: uppercase;
            letter-spacing: 1px;
            margin-bottom: 5px;
        }

        .qr-code img {
            max-width: 100px;
            max-height: 100px;
            border: 2px solid #e5e7eb;
            border-radius: 8px;
            padding: 8px;
            background: white;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
        }


        table {
            width: 100%;
            border-collapse: collapse;
            margin: 0 0 10px 0;
            background: white;
            overflow: hidden;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.05);
        }

        table th {
            background: #ebf1f6;
            color: #1a1a1a;
            text-align: left;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        table th,
        table td {
            border: none;
            padding: 3px 5px 3px 5px;
        }

        table tr:nth-child(even) {
            background: rgba(102, 126, 234, 0.05);
        }

        .text-right {
            text-align: right;
        }

        .amount-total {
            background: #ebf1f6;
            color: #1a1a1a;
            font-weight: bold;
        }

        .payment-details {
            background: linear-gradient(145deg, #fee2e2, #fecaca);
            color: #b91c1c;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 25px;
            font-weight: bold;
            text-align: center;
            border: 2px solid #fca5a5;
        }

        .red {
            color: #b91c1c;
            font-weight: bold;
        }
    </style>
</head>

<body>
    <div class="container">
        <div class="header">
            <div class="header-content">
                @if($invoice->draft)
                <div class="invoice-title">{{ __('invoices.titles.draft_preview') }}</div>
                @else
                <div class="invoice-title">{{ __($documentTitle) }}</div>
                <div class="invoice-number">{{ __('invoices.placeholders.number') }}: {{ $invoice->number }}</div>
                @endif
            </div>

            @if($logoPath)
            <div class="header-logo-container">
                <img src="{{ $logoPath }}" alt="{{ __('invoices.labels.company_logo') }}"
                    class="header-logo">
            </div>
            @endif

            @if(!$logoPath)
            <div style="width: 140px;"></div>
            @endif
            <div class="clearfix"></div>
        </div>

        <div class="parties clearfix">
            <div class="col-left">
                <div class="supplier-info">
                    <h3>{{ __('invoices.fields.supplier') }}</h3>
                    <p><strong>{{ $supplier->name ?? '' }}</strong></p>
                    <p>{{ $supplier->street ?? '' }}</p>
                    <p>{{ $supplier->postalCode ?? '' }} {{ $supplier->city ?? '' }}{{
                        ($supplier->country) ? ',' : '' }} {{ $supplier->country
                        ?? '' }}</p>

                    @if ($supplier->email)
                    <p>{{ $supplier->email }}</p>
                @endif
                @if ($supplier->phone)
                    <p>{{ $supplier->phone }}</p>
                @endif
                @if(!empty($supplier->companyNumber))
                    <p>{{ __('parties.fields.company_number') }}: {{ $supplier->companyNumber }}</p>
                    @endif

                    @if(!empty($supplier->vatNumber))
                    <p>{{ __('parties.fields.vat_number') }}: {{ $supplier->vatNumber }}</p>
                    @endif
                    @if($invoice->registerEntry)
                    <p>{{ $invoice->registerEntry }}</p>
                    @endif
                    @unless($invoice->vatPayer)
                    <p>{{ __('invoices.messages.not_vat_payer') }}</p>
                    @endunless
                </div>
            </div>
            <div class="col-right">
                <div class="customer-info">
                    <h3>{{ __('invoices.fields.customer') }}</h3>
                    <p><strong>{{ $customer->name ?? '' }}</strong></p>
                    <p>{{ $customer->street ?? '' }}</p>
                    <p>{{ $customer->postalCode ?? '' }} {{ $customer->city ?? ''
                        }}{{
                        ($customer->country) ? ',' : '' }} {{ $customer->country ?? '' }}</p>

                    @if ($customer->email)
                    <p>{{ $customer->email }}</p>
                @endif
                @if ($customer->phone)
                    <p>{{ $customer->phone }}</p>
                @endif
                @if(!empty($customer->companyNumber))
                    <p>{{ __('parties.fields.company_number') }}: {{ $customer->companyNumber }}</p>
                    @endif

                    @if(!empty($customer->vatNumber))
                    <p>{{ __('parties.fields.vat_number') }}: {{ $customer->vatNumber }}</p>
                    @endif
                </div>
            </div>
        </div>

        <div class="section clearfix">
            <div class="section-title">{{ __($detailsTitle) }}</div>
            <div class="clearfix">
                <div class="col-left">
                    @if($issueDateFormatted)
                    <div class="info-row">
                        <span class="info-label">{{ __('invoices.fields.issue_date') }}:</span>
                        <span class="info-value">{{ $issueDateFormatted }}</span>
                    </div>
                    @endif
                    @if($taxPointDateFormatted)
                    <div class="info-row">
                        <span class="info-label">{{ __($taxPointDateLabel) }}:</span>
                        <span class="info-value">{{ $taxPointDateFormatted }}</span>
                    </div>
                    @endif
                    @if($dueDays !== null)
                    <div class="info-row">
                        <span class="info-label">{{ __('invoices.fields.due_in') }}:</span>
                        <span class="info-value">{{ $dueDays }} {{ __('invoices.units.days') }}</span>
                    </div>
                    @endif
                    @if($dueDateFormatted)
                    <div class="info-row">
                        <span class="info-label red">{{ __('invoices.fields.due_date') }}:</span>
                        <span class="info-value red">{{ $dueDateFormatted }}</span>
                    </div>
                    @endif
                </div>

                <div class="col-right">
                    @if($paymentMethod)
                    <div class="info-row">
                        <span class="info-label">{{ __('invoices.fields.payment_method') }}:</span>
                        <span class="info-value">{{ __('payment_methods.methods.' . $paymentMethod->value) }}</span>
                    </div>
                    @endif

                    @if($invoice->number && !$correction)
                    <div class="info-row">
                        <span class="info-label">{{ __('invoices.fields.number') }}:</span>
                        <span class="info-value">{{ $invoice->number }}</span>
                    </div>
                    @endif

                    @if($invoice->constantSymbol)
                    <div class="info-row">
                        <span class="info-label">{{ __('invoices.fields.constant_symbol') }}:</span>
                        <span class="info-value">{{ $invoice->constantSymbol }}</span>
                    </div>
                    @endif

                    @if($invoice->specificSymbol)
                    <div class="info-row">
                        <span class="info-label">{{ __('invoices.fields.specific_symbol') }}:</span>
                        <span class="info-value">{{ $invoice->specificSymbol }}</span>
                    </div>
                    @endif
                </div>
            </div>
        </div>

        <!-- Invoice amounts -->
        @if($correction)
        @include('pdfs.partials.correction')
        @endif
        <div class="section section-red">
            <div class="section-title">{{ __($itemsTitle) }}</div>
            @if($invoiceProductsFormatted && count($invoiceProductsFormatted) > 0)
            <!-- Structured data from JSON -->
            <table>
                <thead>
                    <tr>
                        <th>{{ __('invoices.placeholders.item_name') }}</th>
                        <th>{{ __('invoices.placeholders.item_quantity') }}</th>
                        <th>{{ __('invoices.placeholders.item_unit') }}</th>
                        <th>{{ __('invoices.placeholders.item_price') }}</th>
                        @if($invoice->vatPayer)
                        <th>{{ __('invoices.vat_lines.fields.rate') }}</th>
                        @endif
                        <th class="text-right">{{ $invoice->vatPayer ? __('invoices.fields.item_base') : __('invoices.fields.total') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($invoiceProductsFormatted as $item)
                    <tr>
                        <td>{{ $item['name'] ?? __('invoices.placeholders.unnamed_product') }}</td>
                        <td>{{ $item['quantity_formatted'] }}</td>
                        <td>{{ __('invoices.units.' . $item['unit']) }}</td>
                        <td>{{ $item['price_formatted'] }}</td>
                        @if($invoice->vatPayer)
                        <td>{{ $item['tax_rate_formatted'] }}%</td>
                        @endif
                        <td class="text-right">{{ $item['base_formatted'] }}</td>
                    </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr class="amount-total">
                        <td colspan="{{ $invoice->vatPayer ? 5 : 4 }}"><strong>{{ __($totalLabel) }}</strong></td>
                        <td class="text-right"><strong>
                                {{ $paymentAmountFormatted }}
                            </strong></td>
                    </tr>
                </tfoot>
            </table>
            @if($invoice->vatPayer)
            <table style="margin-top: 10px;">
                <thead>
                    <tr>
                        <th>{{ __('invoices.vat_lines.fields.rate') }}</th>
                        <th class="text-right">{{ __('invoices.vat_lines.fields.base') }}</th>
                        <th class="text-right">{{ __('invoices.vat_lines.fields.vat') }}</th>
                        <th class="text-right">{{ __('invoices.vat_lines.fields.total') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($vatLinesFormatted as $vatLine)
                    <tr>
                        <td>{{ $vatLine['rate_formatted'] }}%</td>
                        <td class="text-right">{{ $vatLine['base_formatted'] }}</td>
                        <td class="text-right">{{ $vatLine['vat_formatted'] }}</td>
                        <td class="text-right">{{ $vatLine['total_formatted'] }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
            @endif

            @if($invoice->notes)
            <div
                style="margin-top: 15px; padding: 5px; background: #f1f5f9; border-radius: 8px; border: 2px solid #e2e8f0;">
                <strong>{{ __('invoices.fields.invoice_note') }}:</strong>
                <p style="margin-top: 8px;">{{ $invoice->notes }}</p>
            </div>
            @endif
            @endif
        </div>

        <!-- Payment information and QR code -->
        <div class="clearfix">
            <div class="@if(isset($hasQrCode) && $hasQrCode && !empty($qrCode))col-left @endif">
                <div class="payment-info">
                    <div class="payment-info-title">{{ __('invoices.sections.payment_info') }}</div>

                    @if(!empty($bankName))
                    <div class="info-row">
                        <span class="info-label">{{ __('parties.bank_accounts.fields.bank_name') }}:</span>
                        <span class="info-value">{{ $bankName }}</span>
                    </div>
                @endif

                    @if(!empty($accountNumber) && !empty($bankCode))
                    <div class="info-row">
                        <span class="info-label">{{ __('parties.bank_accounts.fields.number') }}:</span>
                        <span class="info-value">{{ $accountNumber }}/{{ $bankCode }}</span>
                    </div>
                @endif

                    @if(!empty($iban))
                    <div class="info-row">
                        <span class="info-label">{{ __('parties.bank_accounts.fields.iban') }}:</span>
                        <span class="info-value">{{ $iban }}</span>
                    </div>
                @endif

                    @if(!empty($swift))
                    <div class="info-row">
                        <span class="info-label">{{ __('parties.bank_accounts.fields.swift') }}:</span>
                        <span class="info-value">{{ $swift }}</span>
                    </div>
                @endif

                    <div class="info-row">
                        <span class="info-label">{{ __('invoices.fields.amount') }}:</span>
                        <span class="info-value">{{ $paymentAmountFormatted }}</span>
                    </div>
                    @if($refund)
                    <div class="info-row">{{ __('corrective_documents.messages.refund') }}</div>
                    @endif

                    @if($invoice->variableSymbol)
                    <div class="info-row">
                        <span class="info-label">{{ __($correction ? 'invoices.fields.number_short' : 'invoices.fields.number') }}:</span>
                        <span class="info-value">{{ $invoice->variableSymbol->value }}</span>
                    </div>
                    @endif
                </div>
            </div>
            @if(isset($hasQrCode) && $hasQrCode && !empty($qrCode))
            <div class="col-right">
                <div class="qr-code">
                    <div class="payment-info-title">{{ __('invoices.sections.qr_payment') }}</div>
                    <img src="{{ $qrCode }}" alt="{{ __('invoices.sections.qr_payment') }}">
                </div>
            </div>
            @endif
        </div>

    </div>
</body>

</html>
