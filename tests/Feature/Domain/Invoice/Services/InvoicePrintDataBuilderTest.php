<?php

declare(strict_types=1);

namespace Tests\Feature\Domain\Invoice\Services;

use App\Domain\Invoice\Services\InvoicePrintDataBuilder;
use App\Domain\Party\DTO\InvoicingSettings;
use App\Domain\Payment\Enums\PaymentMethodCode;
use App\Domain\Shared\Money\Enums\Currency;
use App\Domain\Shared\Translation\Enums\Language;
use App\Infrastructure\Persistence\Eloquent\Invoice\Mappers\EloquentInvoiceMapper;
use App\Models\IssuedDocument;
use App\Models\PaymentMethod;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class InvoicePrintDataBuilderTest extends TestCase
{
    #[Test]
    public function prints_the_tax_point_date_text_and_payment_method_of_the_stored_invoice(): void
    {
        $invoiceFactory = IssuedDocument::factory();
        $paymentMethodQuery = PaymentMethod::where('slug', PaymentMethodCode::CASH->value);
        $invoice = $invoiceFactory->create(
            [
                'issue_date' => '2026-10-10',
                'tax_point_date' => '2026-09-30',
                'note' => 'Consulting in September',
                'payment_method_id' => $paymentMethodQuery->firstOrFail()->id,
            ],
        );
        $invoiceMapper = app(EloquentInvoiceMapper::class);
        $invoice->load('lines');
        $dto = $invoiceMapper->toDto($invoice);

        $invoicePrintDataBuilder = app(InvoicePrintDataBuilder::class);
        $printData = $invoicePrintDataBuilder->build(
            $dto,
            new InvoicingSettings(
                true,
                null,
                Language::CS,
                Currency::CZK,
                true,
            ),
        );

        $this->assertSame(
            '2026-09-30',
            $printData->taxPointDate?->format('Y-m-d'),
        );
        $this->assertSame('Consulting in September', $printData->notes);
        $this->assertSame(PaymentMethodCode::CASH, $printData->paymentMethod);
    }
}
