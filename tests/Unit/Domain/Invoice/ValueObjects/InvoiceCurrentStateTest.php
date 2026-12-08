<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Invoice\ValueObjects;

use App\Domain\Invoice\DTO\CorrectiveDocumentDTO;
use App\Domain\Invoice\DTO\CorrectiveLineDTO;
use App\Domain\Invoice\DTO\InvoiceDTO;
use App\Domain\Invoice\DTO\InvoiceIssue;
use App\Domain\Invoice\DTO\InvoiceProductDTO;
use App\Domain\Invoice\Enums\InvoiceStatus;
use App\Domain\Invoice\Enums\InvoiceTemplate;
use App\Domain\Invoice\Exceptions\CorrectedLineNotFoundException;
use App\Domain\Invoice\Exceptions\CorrectionBelowZeroException;
use App\Domain\Invoice\ValueObjects\CorrectiveDocumentId;
use App\Domain\Invoice\ValueObjects\DocumentLineId;
use App\Domain\Invoice\ValueObjects\InvoiceCurrentState;
use App\Domain\Invoice\ValueObjects\InvoiceId;
use App\Domain\Invoice\ValueObjects\InvoiceNumber;
use App\Domain\Invoice\ValueObjects\InvoiceTotals;
use App\Domain\Party\DTO\DocumentParties;
use App\Domain\Party\DTO\DocumentPartyDTO;
use App\Domain\Party\ValueObjects\BusinessId;
use App\Domain\Shared\Money\Enums\Currency;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\Shared\Translation\Enums\Language;
use App\Domain\Shared\Unit\Enums\Unit;
use App\Domain\User\ValueObjects\UserId;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The current state of an invoice (PRD issued documents, 4.3): its lines plus the issued corrections.
 */
final class InvoiceCurrentStateTest extends TestCase
{
    #[Test]
    public function the_invoice_lines_with_issued_corrections_and_lines_they_added(): void
    {
        $state = InvoiceCurrentState::of(
            $this->invoice(),
            [
                $this->correction(
                    [
                        [1, '-1'],
                        [
                            null,
                            '2',
                            3,
                        ],
                    ],
                ),
                // A draft does not count
                $this->correction(
                    [[2, '-1']],
                    false,
                ),
            ],
        );

        $quantities = [];
        foreach ($state->lines() as $line) {
            $quantities[$line->line->id->value] = $line->quantity->decimal();
        }
        $this->assertSame([
            1 => '1.000',
            2 => '1.000',
            3 => '2.000',
        ], $quantities);
        // 250 of the invoice; the correction takes 100 back and adds 2 × 50, the draft does not count
        $this->assertTrue(
            $state->total->equals(
                Money::fromString('250', Currency::CZK),
            ),
        );
    }

    #[Test]
    public function the_differences_bring_the_lines_to_the_new_quantities(): void
    {
        $state = InvoiceCurrentState::of($this->invoice(), []);

        $differences = $state->differences([1 => '2', 2 => '0']);

        $this->assertCount(1, $differences);
        $this->assertSame('-1.000', $differences[0]->quantity);
        $this->assertSame(2, $differences[0]->correctedLineId?->value);
        $this->assertSame('50', $differences[0]->price->amount);
    }

    #[Test]
    public function corrections_issued_in_another_order_than_created_still_add_up(): void
    {
        // The older draft was issued after the newer one had added a piece
        $state = InvoiceCurrentState::of(
            $this->invoice(),
            [
                $this->correction([[2, '-2']]),
                $this->correction([[2, '1']]),
            ],
        );

        $lines = $state->lines();
        $this->assertSame('0.000', $lines[1]->quantity->decimal());
    }

    #[Test]
    public function cancelling_every_line_cancels_the_invoice(): void
    {
        $state = InvoiceCurrentState::of($this->invoice(), []);

        $corrected = $state->applied(
            $state->differences([1 => '0', 2 => '0']),
        );

        $this->assertFalse($state->isCancelled());
        $this->assertTrue($corrected->isCancelled());
    }

    #[Test]
    public function a_quantity_never_falls_below_zero(): void
    {
        $state = InvoiceCurrentState::of($this->invoice(), []);

        $this->expectException(CorrectionBelowZeroException::class);
        $state->differences([1 => '-0.001']);
    }

    #[Test]
    public function a_line_outside_the_state_is_refused(): void
    {
        $state = InvoiceCurrentState::of($this->invoice(), []);

        $this->expectException(CorrectedLineNotFoundException::class);
        $state->differences([99 => '1']);
    }

    private function invoice(): InvoiceDTO
    {
        $items = [
            $this->line(
                1,
                '2',
                '100',
            ),
            $this->line(
                2,
                '1',
                '50',
            ),
        ];

        return new InvoiceDTO(
            id: InvoiceId::fromInt(10),
            parties: $this->parties(),
            constantSymbol: null,
            specificSymbol: null,
            dueIn: 14,
            totals: InvoiceTotals::fromLines(Currency::CZK, $items),
            totalAmount: Money::fromString('250', Currency::CZK),
            paymentMethodId: null,
            text: null,
            template: InvoiceTemplate::DEFAULT,
            language: Language::CS,
            status: InvoiceStatus::PENDING,
            items: $items,
            issue: $this->issue(),
        );
    }

    /**
     * @param  list<array{0: int|null, 1: string, 2?: int}>  $changes  Corrected line, quantity and the id of an added line
     */
    private function correction(array $changes, bool $issued = true): CorrectiveDocumentDTO
    {
        $lines = [];
        $items = [];
        foreach ($changes as $index => $change) {
            $item = $this->line(
                $change[2] ?? 100 + $index,
                $change[1],
                $change[0] === 1 ? '100' : '50',
            );
            $items[] = $item;
            $lines[] = new CorrectiveLineDTO(
                $item,
                $change[0] === null ? null : DocumentLineId::fromInt($change[0]),
            );
        }
        $totals = InvoiceTotals::fromLines(Currency::CZK, $items);

        return new CorrectiveDocumentDTO(
            id: CorrectiveDocumentId::fromInt(20),
            invoiceId: InvoiceId::fromInt(10),
            invoiceNumber: new InvoiceNumber('20260001'),
            invoiceIssueDate: new DateTimeImmutable('2026-03-10'),
            reason: 'Oprava',
            parties: $this->parties(),
            constantSymbol: null,
            specificSymbol: null,
            dueIn: 14,
            totals: $totals,
            totalAmount: $totals->total(),
            paymentMethodId: null,
            template: InvoiceTemplate::DEFAULT,
            language: Language::CS,
            vatPayer: false,
            lines: $lines,
            issue: $issued ? $this->issue() : null,
        );
    }

    private function line(
        int $id,
        string $quantity,
        string $price,
    ): InvoiceProductDTO {
        return new InvoiceProductDTO(
            id: DocumentLineId::fromInt($id),
            productId: null,
            name: 'Line ' . $id,
            quantity: $quantity,
            unit: Unit::PIECES,
            price: Money::fromString($price, Currency::CZK),
            taxRate: '0',
        );
    }

    private function issue(): InvoiceIssue
    {
        return new InvoiceIssue(
            number: new InvoiceNumber('20260001'),
            date: new DateTimeImmutable('2026-03-10'),
            taxPointDate: new DateTimeImmutable('2026-03-10'),
            issuedAt: new DateTimeImmutable('2026-03-10 10:00'),
            issuedBy: UserId::fromInt(1),
            vatPayer: false,
            registerEntry: null,
            qrPayment: true,
        );
    }

    private function parties(): DocumentParties
    {
        $party = new DocumentPartyDTO(
            'Party',
            null,
            null,
            null,
            null,
            null,
        );

        return new DocumentParties(
            businessId: BusinessId::fromInt(1),
            contactId: null,
            bankAccountId: null,
            supplier: $party,
            customer: $party,
            account: null,
        );
    }
}
