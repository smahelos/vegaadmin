<?php

declare(strict_types=1);

namespace Tests\Feature\Domain\Invoice\Services;

use App\Domain\Invoice\DTO\CorrectiveDocumentDTO;
use App\Domain\Invoice\DTO\CorrectiveLineDTO;
use App\Domain\Invoice\DTO\InvoiceIssue;
use App\Domain\Invoice\DTO\InvoiceProductDTO;
use App\Domain\Invoice\Enums\InvoiceTemplate;
use App\Domain\Invoice\Services\InvoicePrintDataBuilder;
use App\Domain\Invoice\ValueObjects\CorrectiveDocumentId;
use App\Domain\Invoice\ValueObjects\DocumentLineId;
use App\Domain\Invoice\ValueObjects\InvoiceId;
use App\Domain\Invoice\ValueObjects\InvoiceNumber;
use App\Domain\Invoice\ValueObjects\InvoiceTotals;
use App\Domain\Party\DTO\DocumentAccountDTO;
use App\Domain\Party\DTO\DocumentParties;
use App\Domain\Party\DTO\DocumentPartyDTO;
use App\Domain\Party\DTO\InvoicingSettings;
use App\Domain\Party\ValueObjects\BusinessId;
use App\Domain\Payment\Contracts\QrPaymentServiceInterface;
use App\Domain\Payment\Enums\PaymentMethodCode;
use App\Domain\Payment\ValueObjects\BankAccount;
use App\Domain\Payment\ValueObjects\PaymentMethodId;
use App\Domain\Shared\Geography\Enums\Country;
use App\Domain\Shared\Money\Enums\Currency;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\Shared\Translation\Enums\Language;
use App\Domain\Shared\Unit\Enums\Unit;
use App\Domain\User\ValueObjects\UserId;
use App\Models\PaymentMethod;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsParties;
use Tests\Support\Fakes\Payment\CapturingQrPaymentService;
use Tests\Support\RendersInvoicePdfHtml;
use Tests\TestCase;

/**
 * The PDF of a corrective document (PRD issued documents, 4.4; A19, A20, A23): the title by type, the corrected
 * invoice, the reason, the day of the correction and only the differences; a QR payment only of a positive one.
 */
final class CorrectiveDocumentPdfTest extends TestCase
{
    use BuildsParties;
    use RendersInvoicePdfHtml;

    private CapturingQrPaymentService $qr;

    protected function setUp(): void
    {
        parent::setUp();

        $this->qr = new CapturingQrPaymentService;
        $this->app->instance(QrPaymentServiceInterface::class, $this->qr);
    }

    /**
     * @return array<string, array{0: InvoiceTemplate, 1: bool}>
     */
    public static function templates(): array
    {
        return [
            'default' => [InvoiceTemplate::DEFAULT, true],
            'modern' => [InvoiceTemplate::MODERN, true],
            'minimal' => [InvoiceTemplate::MINIMAL, true],
            'default non-payer' => [InvoiceTemplate::DEFAULT, false],
            'modern non-payer' => [InvoiceTemplate::MODERN, false],
            'minimal non-payer' => [InvoiceTemplate::MINIMAL, false],
        ];
    }

    #[Test]
    #[DataProvider('templates')]
    public function prints_the_corrected_invoice_the_reason_and_only_the_differences(
        InvoiceTemplate $template,
        bool $vatPayer,
    ): void {
        // The payer's correction raises the price, the non-payer's lowers it
        $html = $this->html(
            $this->document(
                $template,
                $vatPayer,
                $vatPayer ? '1' : '-1',
            ),
        );

        $title = $vatPayer ? 'Opravný daňový doklad' : 'Opravný doklad';
        foreach (
            [
                $title,
                'Číslo: 20260007',
                'Číslo opravované faktury',
                '20260001',
                '10. 3. 2026',
                'Vrácení zboží',
                'Den uskutečnění opravy',
                '12. 3. 2026',
                'Rozdíl celkem',
            ] as $text
        ) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringNotContainsString('Faktura', $html);
        if ($vatPayer) {
            $this->assertStringNotContainsString('Neplátce DPH', $html);
            $this->assertStringContainsString(CapturingQrPaymentService::IMAGE, $html);
            $this->assertStringContainsString('Datum splatnosti', $html);
        } else {
            $this->assertStringNotContainsString('Opravný daňový doklad', $html);
            $this->assertStringContainsString('Neplátce DPH', $html);
            $this->assertStringNotContainsString(CapturingQrPaymentService::IMAGE, $html);
            $this->assertStringNotContainsString('Datum splatnosti', $html);
            $this->assertStringContainsString('Rozdíl vám vrátíme nebo započteme.', $html);
        }
        $this->assertSnapshot(
            $html,
            'corrective_' . $template->value . ($vatPayer ? '' : '_non_payer'),
        );
    }

    #[Test]
    public function a_positive_correction_is_paid_with_the_invoices_variable_symbol(): void
    {
        $this->html(
            $this->document(
                InvoiceTemplate::DEFAULT,
                true,
                '2',
            ),
        );

        $this->assertNotNull($this->qr->payload);
        $this->assertSame('20260001', $this->qr->payload->variableSymbol?->value);
        $this->assertTrue(
            $this->qr->payload->amount->equals(
                Money::fromString('242', Currency::CZK),
            ),
        );
    }

    #[Test]
    public function a_negative_or_zero_correction_prints_no_qr_payment(): void
    {
        foreach (['-1', null] as $quantity) {
            $this->qr->payload = null;
            $html = $this->html(
                $this->document(
                    InvoiceTemplate::DEFAULT,
                    true,
                    $quantity,
                ),
            );

            $this->assertNull($this->qr->payload);
            $this->assertStringNotContainsString(CapturingQrPaymentService::IMAGE, $html);
        }
    }

    private function html(CorrectiveDocumentDTO $document): string
    {
        $builder = app(InvoicePrintDataBuilder::class);

        return $this->renderPdfHtml(
            $builder->buildCorrection(
                $document,
                new InvoicingSettings(
                    $document->vatPayer,
                    null,
                    Language::CS,
                    Currency::CZK,
                    true,
                ),
            ),
        );
    }

    /**
     * @param  string|null  $quantity  The signed quantity of the one difference line; null for a correction without lines
     */
    private function document(
        InvoiceTemplate $template,
        bool $vatPayer,
        ?string $quantity,
    ): CorrectiveDocumentDTO {
        $lines = [];
        $items = [];
        if ($quantity !== null) {
            $item = new InvoiceProductDTO(
                id: DocumentLineId::fromInt(2),
                productId: null,
                name: 'Snapshot consulting',
                quantity: $quantity,
                unit: Unit::HOURS,
                price: Money::fromString('100', Currency::CZK),
                taxRate: $vatPayer ? '21' : '0',
            );
            $items[] = $item;
            $lines[] = new CorrectiveLineDTO(
                $item,
                DocumentLineId::fromInt(1),
            );
        }
        $totals = InvoiceTotals::fromLines(Currency::CZK, $items);
        $paymentMethodQuery = PaymentMethod::where('slug', PaymentMethodCode::BANK_ACCOUNT->value);
        $supplier = DocumentPartyDTO::fromProfile(
            $this->profile(
                'Snapshot Supplier s.r.o.',
                '27074358',
                address: $this->brnoAddress(),
            ),
        );
        $customer = DocumentPartyDTO::fromProfile(
            $this->profile(
                'Snapshot Customer s.r.o.',
                address: $this->brnoAddress(),
            ),
        );

        return new CorrectiveDocumentDTO(
            id: CorrectiveDocumentId::fromInt(7),
            invoiceId: InvoiceId::fromInt(1),
            invoiceNumber: new InvoiceNumber('20260001'),
            invoiceIssueDate: new DateTimeImmutable('2026-03-10'),
            reason: 'Vrácení zboží',
            parties: new DocumentParties(
                businessId: BusinessId::fromInt(1),
                contactId: null,
                bankAccountId: null,
                supplier: $supplier,
                customer: $customer,
                account: new DocumentAccountDTO(
                    BankAccount::fromParts(
                        null,
                        '2001234561',
                        '2010',
                        Country::CZ,
                        null,
                    ),
                    'Snapshot bank',
                ),
            ),
            constantSymbol: null,
            specificSymbol: null,
            dueIn: 14,
            totals: $totals,
            totalAmount: $totals->total(),
            paymentMethodId: PaymentMethodId::fromInt($paymentMethodQuery->sole()->id),
            template: $template,
            language: Language::CS,
            vatPayer: $vatPayer,
            lines: $lines,
            issue: new InvoiceIssue(
                number: new InvoiceNumber('20260007'),
                date: new DateTimeImmutable('2026-03-15'),
                taxPointDate: new DateTimeImmutable('2026-03-12'),
                issuedAt: new DateTimeImmutable('2026-03-15 10:00'),
                issuedBy: UserId::fromInt(1),
                vatPayer: $vatPayer,
                registerEntry: 'C 12345 vedená u Městského soudu v Praze',
                qrPayment: true,
            ),
        );
    }

    private function assertSnapshot(string $html, string $name): void
    {
        $normalized = trim(
            preg_replace(
                '/[ \t]+$/m',
                '',
                preg_replace(
                    '/[ \t]+/',
                    ' ',
                    str_replace(
                        "\r\n",
                        "\n",
                        $html,
                    ),
                ),
            ),
        );
        $snapshot = __DIR__ . '/__snapshots__/' . $name . '.html';
        if (getenv('UPDATE_PDF_SNAPSHOTS') === '1') {
            file_put_contents($snapshot, $normalized);
        }
        $this->assertFileExists($snapshot);
        $this->assertSame(
            file_get_contents($snapshot),
            $normalized,
        );
    }
}
