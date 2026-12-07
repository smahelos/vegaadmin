<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Application\Invoice\Commands\CreateCorrectiveDocument;
use App\Application\Invoice\Commands\IssueCorrectiveDocument;
use App\Application\Invoice\Commands\IssueInvoice;
use App\Application\Invoice\Queries\GetCorrectiveDocumentCreateForm;
use App\Domain\Invoice\DTO\CorrectiveDocumentDTO;
use App\Domain\Invoice\DTO\InvoiceProductWriteData;
use App\Domain\Invoice\ValueObjects\InvoiceId;
use App\Domain\Invoice\ValueObjects\InvoiceNumber;
use App\Domain\Invoice\ValueObjects\InvoiceTotals;
use App\Domain\Party\DTO\DocumentPartyDTO;
use App\Domain\Party\DTO\PartyProfile;
use App\Domain\Party\ValueObjects\Address;
use App\Domain\Shared\Geography\Enums\Country;
use App\Domain\Shared\Money\Enums\Currency;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\Shared\Unit\Enums\Unit;
use App\Domain\User\ValueObjects\UserId;
use App\Models\Business;
use App\Models\IssuedDocument;
use App\Models\IssuedDocumentLine;
use App\Models\User;
use DateTimeImmutable;

/**
 * An invoice issued through the use case, with its total, VAT lines and stored PDF, as corrective documents start
 * from. The test class also uses RunsUseCases.
 */
trait BuildsIssuedInvoices
{
    /**
     * @param  list<array{0: string, 1: string, 2: string, 3: string}>  $lines  Name, quantity, unit price and VAT rate
     */
    private function issuedInvoiceOf(
        User $user,
        Business $business,
        array $lines,
        string $number = '20260001',
    ): IssuedDocument {
        $writeLines = [];
        foreach ($lines as [$name, $quantity, $price, $rate]) {
            $writeLines[] = new InvoiceProductWriteData(
                name: $name,
                quantity: $quantity,
                unit: Unit::PIECES,
                price: Money::fromString($price, Currency::CZK),
                taxRate: $rate,
            );
        }
        $totals = InvoiceTotals::forSupplier(
            Currency::CZK,
            $writeLines,
            (bool) $business->is_vat_payer,
        );
        $documentFactory = IssuedDocument::factory();
        $draftFactory = $documentFactory->draft();
        $draft = $draftFactory->create(
            [
                'user_id' => $user->id,
                'business_id' => $business->id,
                'currency' => 'CZK',
                'total' => $totals->total()->amount,
                'due_in' => 14,
                'account_number' => '2001234561',
                'account_bank_code' => '2010',
                'account_country' => 'CZ',
            ],
        );
        $lineFactory = IssuedDocumentLine::factory();
        foreach ($lines as [$name, $quantity, $price, $rate]) {
            $lineFactory->create(
                [
                    'document_id' => $draft->id,
                    'product_id' => null,
                    'is_custom_product' => true,
                    'name' => $name,
                    'quantity' => $quantity,
                    'price' => $price,
                    'currency' => 'CZK',
                    'tax_rate' => $rate,
                ],
            );
        }
        $owner = UserId::fromInt($user->id);
        $this->runAs(
            $owner,
            new IssueInvoice(
                $owner,
                InvoiceId::fromInt($draft->id),
                new InvoiceNumber($number),
                new DateTimeImmutable('2026-03-10'),
                null,
            ),
        );

        return $draft->fresh();
    }

    /**
     * The quantities of the invoice's current state, which a new correction starts from.
     *
     * @return array<int, string>
     */
    private function basisOf(User $user, int $invoiceId): array
    {
        $owner = UserId::fromInt($user->id);
        $form = $this->runAs(
            $owner,
            new GetCorrectiveDocumentCreateForm(
                $owner,
                InvoiceId::fromInt($invoiceId),
            ),
        );

        return $form->state->quantitiesAfter([]);
    }

    /** A draft corrective document of the invoice that cancels its first line. */
    private function correctionDraftOf(User $user, IssuedDocument $invoice): CorrectiveDocumentDTO
    {
        $owner = UserId::fromInt($user->id);
        $lineQuery = IssuedDocumentLine::where('document_id', $invoice->id);
        $lineQuery->orderBy('id');
        $firstLine = $lineQuery->firstOrFail();

        return $this->runAs(
            $owner,
            new CreateCorrectiveDocument(
                $owner,
                InvoiceId::fromInt($invoice->id),
                'Vrácení zboží',
                DocumentPartyDTO::fromProfile(
                    new PartyProfile(
                        name: 'Odběratel',
                        shortName: null,
                        registrationNumber: null,
                        vatNumber: null,
                        email: null,
                        phone: null,
                        note: null,
                        address: Address::fromParts(
                            'Hlavní 1',
                            'Brno',
                            '602 00',
                            Country::CZ,
                        ),
                    ),
                ),
                false,
                $this->basisOf($user, $invoice->id),
                [$firstLine->id => '0'],
                [],
            ),
        );
    }

    private function issueCorrection(
        User $user,
        CorrectiveDocumentDTO $document,
        string $number,
    ): void {
        $owner = UserId::fromInt($user->id);
        $this->runAs(
            $owner,
            new IssueCorrectiveDocument(
                $owner,
                $document->id,
                new InvoiceNumber($number),
                new DateTimeImmutable('2026-03-12'),
                null,
            ),
        );
    }
}
