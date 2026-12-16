<?php

declare(strict_types=1);

namespace App\Livewire\ReceivedDocument\Forms;

use App\Domain\ReceivedDocument\DTO\ReceivedDocumentDTO;
use App\Domain\ReceivedDocument\Enums\ReceivedDocumentType;
use App\Domain\ReceivedDocument\Exceptions\LinesDoNotMatchTotalException;
use App\Domain\ReceivedDocument\Exceptions\LinesDoNotMatchVatSummaryException;
use App\Domain\ReceivedDocument\Exceptions\ReceiptAboveLimitException;
use App\Domain\ReceivedDocument\ValueObjects\OtherExpense;
use App\Domain\ReceivedDocument\ValueObjects\Receipt;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentCategoryId;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentLine;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedInvoice;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedTaxDocument;
use App\Domain\Shared\Money\Enums\Currency;
use App\Domain\Shared\Money\Exceptions\NegativeAmountException;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\Shared\Tax\ValueObjects\VatLine;
use App\Http\Requests\Rules\AmountRule;
use DateTimeImmutable;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Livewire\Form;

/**
 * The fields of a received document other than its parties and attachments: the type, the supplier's number and
 * dates, both VAT payer flags, the VAT summary or the total, and the lines (PRD_RECEIVED_DOCUMENTS 3.1). The input is
 * checked here; the Domain types check the business rules when document() builds them.
 */
final class ReceivedDocumentDetailsForm extends Form
{
    /** The largest amount decimal(18,2) holds. */
    private const MAX_AMOUNT = 'max:9999999999999999.99';

    public string $type = '';

    public string $number = '';

    public string $reference = '';

    public string $issueDate = '';

    public string $taxPointDate = '';

    public string $expenseDate = '';

    public string $receivedDate = '';

    public string $dueDate = '';

    public bool $customerVatPayer = false;

    public bool $supplierVatPayer = false;

    public string $total = '';

    public string $currency = '';

    public string $note = '';

    /** @var list<array{rate: string, base: string, vat: string, total: string}> */
    public array $vatLines = [];

    /** @var list<array{description: string, category_id: string, small_asset: bool, rate: string, amount: string}> */
    public array $lines = [];

    public function documentType(): ?ReceivedDocumentType
    {
        return ReceivedDocumentType::tryFrom($this->type);
    }

    public function isTaxDocument(): bool
    {
        $type = $this->documentType();

        return $type !== null && $type !== ReceivedDocumentType::OTHER_EXPENSE;
    }

    /** A received invoice or receipt between two VAT payers states a VAT summary (PRD 3.2). */
    public function hasVat(): bool
    {
        return $this->isTaxDocument() && $this->customerVatPayer && $this->supplierVatPayer;
    }

    public function isReceipt(): bool
    {
        return $this->documentType() === ReceivedDocumentType::RECEIPT;
    }

    /**
     * A new document is a received invoice with one VAT line and one line for the whole document (PRD 4.1).
     */
    public function start(Currency $currency, string $rate): void
    {
        $this->type = ReceivedDocumentType::RECEIVED_INVOICE->value;
        $this->currency = $currency->value;
        $this->vatLines = [$this->emptyVatLine($rate)];
        $this->lines = [$this->emptyLine()];
    }

    public function fillFromDocument(ReceivedDocumentDTO $stored): void
    {
        $document = $stored->document;
        $this->type = match (true) {
            $document instanceof ReceivedInvoice => ReceivedDocumentType::RECEIVED_INVOICE->value,
            $document instanceof Receipt => ReceivedDocumentType::RECEIPT->value,
            default => ReceivedDocumentType::OTHER_EXPENSE->value,
        };
        $this->reference = $stored->reference ?? '';
        $this->note = $stored->note ?? '';
        $total = $stored->total();
        $this->currency = $total->currency->value;
        $this->total = $total->amount;
        $taxDocument = $stored->taxDocument();
        if ($taxDocument === null) {
            $date = $stored->date();
            $this->expenseDate = $date->format('Y-m-d');
        } else {
            $this->number = $taxDocument->number;
            $this->issueDate = $taxDocument->issueDate->format('Y-m-d');
            $this->taxPointDate = $taxDocument->taxPointDate->format('Y-m-d');
            $this->receivedDate = $taxDocument->receivedDate?->format('Y-m-d') ?? '';
            $dueDate = $stored->dueDate();
            $this->dueDate = $dueDate?->format('Y-m-d') ?? '';
            $this->customerVatPayer = $taxDocument->customerVatPayer;
            $this->supplierVatPayer = $taxDocument->supplierVatPayer;
        }

        $this->vatLines = [];
        foreach ($taxDocument?->vatLines ?? [] as $vatLine) {
            $this->vatLines[] = [
                'rate' => $vatLine->rate,
                'base' => $vatLine->base->amount,
                'vat' => $vatLine->vat->amount,
                'total' => $vatLine->total()->amount,
            ];
        }

        $this->lines = [];
        foreach ($stored->lines() as $line) {
            $this->lines[] = [
                'description' => $line->description,
                'category_id' => (string) $line->categoryId->value,
                'small_asset' => $line->smallAsset,
                'rate' => $line->rate ?? '',
                'amount' => $line->amount->amount,
            ];
        }
    }

    public function addVatLine(string $rate): void
    {
        $this->vatLines[] = $this->emptyVatLine($rate);
    }

    public function removeVatLine(int $index): void
    {
        unset($this->vatLines[$index]);
        $this->vatLines = array_values($this->vatLines);
    }

    public function addLine(): void
    {
        $line = $this->emptyLine();
        $line['rate'] = $this->vatLines[0]['rate'] ?? '';
        $this->lines[] = $line;
    }

    public function removeLine(int $index): void
    {
        unset($this->lines[$index]);
        $this->lines = array_values($this->lines);
    }

    /**
     * The base and VAT of a receipt's rate from the total the user entered (PRD 4.2); left as they are while the
     * total or the rate cannot be read.
     */
    public function computeReceiptVat(int $index): void
    {
        $vatLine = $this->vatLines[$index] ?? null;
        $currency = Currency::tryFrom($this->currency);
        if (
            $vatLine === null
            || $currency === null
            || preg_match(AmountRule::PATTERN, $vatLine['total']) !== 1
            || preg_match('/^\d{1,3}(\.\d{1,2})?$/', $vatLine['rate']) !== 1
        ) {
            return;
        }

        $computed = VatLine::fromReceiptTotal(
            $vatLine['rate'],
            Money::fromString($vatLine['total'], $currency),
        );
        $this->vatLines[$index]['base'] = $computed->base->amount;
        $this->vatLines[$index]['vat'] = $computed->vat->amount;
    }

    /**
     * While the document has one line, the line takes the whole document: the base and rate of its only VAT line,
     * or its total.
     */
    public function fillSingleLine(): void
    {
        if (count($this->lines) !== 1) {
            return;
        }

        if (!$this->hasVat()) {
            $this->lines[0]['rate'] = '';
            $this->lines[0]['amount'] = $this->total;

            return;
        }

        if (count($this->vatLines) === 1) {
            $this->lines[0]['rate'] = $this->vatLines[0]['rate'];
            $this->lines[0]['amount'] = $this->vatLines[0]['base'];
        }
    }

    /**
     * Trims the number and fills an empty DUZP with the issue date (PRD 3.1) before validation.
     */
    public function prepare(): void
    {
        $this->number = trim($this->number);
        $this->reference = trim($this->reference);
        if (trim($this->taxPointDate) === '') {
            $this->taxPointDate = $this->issueDate;
        }
    }

    /**
     * The fields the type has are required, the ones it lacks are left out of the document (PRD 3.1).
     *
     * @param  list<string>  $taxRates
     * @param  list<int>  $categoryIds
     * @return array<string, list<string|object>>
     */
    public function inputRules(array $taxRates, array $categoryIds): array
    {
        $taxDocument = $this->isTaxDocument() ? 'required' : 'exclude';
        $withVat = $this->hasVat() ? 'required' : 'exclude';
        $withoutVat = $this->hasVat() ? 'exclude' : 'required';
        $invoice = $this->documentType() === ReceivedDocumentType::RECEIVED_INVOICE ? 'nullable' : 'exclude';
        $otherExpense = $this->isTaxDocument() ? 'exclude' : 'required';
        // `numeric` makes `max` compare the value, not the length of the string
        $amount = [
            'required',
            'string',
            new AmountRule,
            'numeric',
            self::MAX_AMOUNT,
        ];
        $receiptTotal = ['exclude'];
        if ($this->hasVat() && $this->isReceipt()) {
            // The total of a receipt's rate only computes the base and VAT, but a malformed one must not keep the old ones
            $receiptTotal = [
                'nullable',
                ...array_slice($amount, 1),
            ];
        }

        return [
            'type' => [
                'required',
                Rule::enum(ReceivedDocumentType::class),
            ],
            'number' => [
                $taxDocument,
                'string',
                'max:50',
            ],
            'reference' => [
                'nullable',
                'string',
                'max:255',
            ],
            'issueDate' => [
                $taxDocument,
                'date_format:Y-m-d',
            ],
            'taxPointDate' => [
                $taxDocument,
                'date_format:Y-m-d',
            ],
            'receivedDate' => [
                $withVat,
                'date_format:Y-m-d',
            ],
            'dueDate' => [
                $invoice,
                'date_format:Y-m-d',
            ],
            'expenseDate' => [
                $otherExpense,
                'date_format:Y-m-d',
            ],
            'customerVatPayer' => [$taxDocument, 'boolean'],
            'supplierVatPayer' => [$taxDocument, 'boolean'],
            'total' => [
                $withoutVat,
                'string',
                new AmountRule,
                'numeric',
                self::MAX_AMOUNT,
            ],
            'currency' => [
                'required',
                Rule::enum(Currency::class),
            ],
            'note' => [
                'nullable',
                'string',
                'max:65535',
            ],
            'vatLines' => [
                $withVat,
                'array',
                'min:1',
            ],
            'vatLines.*.rate' => [
                $withVat,
                'string',
                'distinct',
                Rule::in($taxRates),
            ],
            'vatLines.*.base' => $this->hasVat() ? $amount : ['exclude'],
            'vatLines.*.vat' => $this->hasVat() ? $amount : ['exclude'],
            'vatLines.*.total' => $receiptTotal,
            'lines' => [
                'required',
                'array',
                'min:1',
            ],
            'lines.*.description' => [
                'required',
                'string',
                'max:255',
            ],
            'lines.*.category_id' => [
                'required',
                Rule::in($categoryIds),
            ],
            'lines.*.small_asset' => ['boolean:strict'],
            'lines.*.rate' => [
                $withVat,
                'string',
                Rule::in($taxRates),
            ],
            'lines.*.amount' => $amount,
        ];
    }

    /**
     * @return array<string, string>
     */
    public function inputAttributes(): array
    {
        $attributes = [];
        foreach (
            [
                'type' => 'fields.type',
                'number' => 'fields.number',
                'reference' => 'fields.reference',
                'issueDate' => 'fields.issue_date',
                'taxPointDate' => 'fields.tax_point_date',
                'receivedDate' => 'fields.received_date',
                'dueDate' => 'fields.due_date',
                'expenseDate' => 'fields.expense_date',
                'customerVatPayer' => 'fields.is_customer_vat_payer',
                'supplierVatPayer' => 'fields.is_supplier_vat_payer',
                'total' => 'fields.total',
                'currency' => 'fields.currency',
                'note' => 'fields.note',
                'vatLines' => 'fields.vat_lines',
                'vatLines.*.rate' => 'vat_lines.fields.rate',
                'vatLines.*.base' => 'vat_lines.fields.base',
                'vatLines.*.vat' => 'vat_lines.fields.vat',
                'vatLines.*.total' => 'vat_lines.fields.total',
                'lines' => 'fields.lines',
                'lines.*.description' => 'lines.fields.description',
                'lines.*.category_id' => 'lines.fields.category',
                'lines.*.small_asset' => 'lines.fields.small_asset',
                'lines.*.rate' => 'lines.fields.rate',
                'lines.*.amount' => 'lines.fields.amount',
            ] as $property => $key
        ) {
            $attributes[$property] = __('received_documents.' . $key);
        }

        return $attributes;
    }

    /**
     * Call after validate(): the document of its type, as the Domain accepts it.
     *
     * @throws LinesDoNotMatchTotalException
     * @throws LinesDoNotMatchVatSummaryException
     * @throws ReceiptAboveLimitException
     * @throws NegativeAmountException
     */
    public function document(): ReceivedInvoice|Receipt|OtherExpense
    {
        $currency = Currency::from($this->currency);
        $lines = $this->documentLines($currency);
        if (!$this->isTaxDocument()) {
            return new OtherExpense(
                $this->date($this->expenseDate),
                Money::fromString($this->total, $currency),
                $lines,
            );
        }

        if ($this->hasVat()) {
            $vatLines = [];
            foreach ($this->vatLines as $vatLine) {
                $vatLines[] = new VatLine(
                    VatLine::normalizedRate($vatLine['rate']),
                    Money::fromString($vatLine['base'], $currency),
                    Money::fromString($vatLine['vat'], $currency),
                );
            }

            $taxDocument = ReceivedTaxDocument::withVat(
                $this->number,
                $this->date($this->issueDate),
                $this->date($this->taxPointDate),
                $this->date($this->receivedDate),
                $vatLines,
                $lines,
            );
        } else {
            $taxDocument = ReceivedTaxDocument::withoutVat(
                $this->number,
                $this->date($this->issueDate),
                $this->date($this->taxPointDate),
                $this->customerVatPayer,
                $this->supplierVatPayer,
                Money::fromString($this->total, $currency),
                $lines,
            );
        }

        if ($this->isReceipt()) {
            return new Receipt($taxDocument);
        }

        $dueDate = $this->dueDate === '' ? null : $this->date($this->dueDate);

        return new ReceivedInvoice($taxDocument, $dueDate);
    }

    /**
     * @return list<ReceivedDocumentLine>
     */
    private function documentLines(Currency $currency): array
    {
        $lines = [];
        foreach ($this->lines as $line) {
            $rate = null;
            if ($this->hasVat()) {
                $rate = VatLine::normalizedRate($line['rate']);
            }

            $lines[] = new ReceivedDocumentLine(
                trim($line['description']),
                ReceivedDocumentCategoryId::fromInt((int) $line['category_id']),
                $line['small_asset'],
                $rate,
                Money::fromString($line['amount'], $currency),
            );
        }

        return $lines;
    }

    private function date(string $value): DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if ($date === false) {
            throw new InvalidArgumentException('Validated date cannot be read: ' . $value);
        }

        return $date;
    }

    /**
     * @return array{rate: string, base: string, vat: string, total: string}
     */
    private function emptyVatLine(string $rate): array
    {
        return [
            'rate' => $rate,
            'base' => '',
            'vat' => '',
            'total' => '',
        ];
    }

    /**
     * @return array{description: string, category_id: string, small_asset: bool, rate: string, amount: string}
     */
    private function emptyLine(): array
    {
        return [
            'description' => '',
            'category_id' => '',
            'small_asset' => false,
            'rate' => '',
            'amount' => '',
        ];
    }
}
