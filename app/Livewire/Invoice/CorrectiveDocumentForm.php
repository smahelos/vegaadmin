<?php

declare(strict_types=1);

namespace App\Livewire\Invoice;

use App\Application\Invoice\Commands\CreateCorrectiveDocument;
use App\Application\Invoice\Commands\UpdateCorrectiveDocument;
use App\Application\Invoice\DTO\CorrectiveDocumentFormDTO;
use App\Application\Invoice\Presenters\InvoiceDetailPresenter;
use App\Application\Invoice\Queries\GetCorrectiveDocumentCreateForm;
use App\Application\Invoice\Queries\GetCorrectiveDocumentForEdit;
use App\Domain\Invoice\DTO\CorrectiveLineWriteData;
use App\Domain\Invoice\Exceptions\CorrectionBelowZeroException;
use App\Domain\Invoice\Exceptions\CurrentStateChangedException;
use App\Domain\Invoice\Exceptions\NonPayerVatRateException;
use App\Domain\Invoice\ValueObjects\CorrectiveDocumentId;
use App\Domain\Invoice\ValueObjects\InvoiceCurrentState;
use App\Domain\Invoice\ValueObjects\InvoiceId;
use App\Domain\Invoice\ValueObjects\InvoiceTotals;
use App\Domain\Invoice\ValueObjects\Quantity;
use App\Domain\Party\DTO\DocumentPartyDTO;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\Shared\Unit\Enums\Unit;
use App\Http\Requests\Rules\AmountRule;
use App\Livewire\Party\EditsPartyDetails;
use App\Livewire\Party\Forms\PartyDetailsForm;
use App\Livewire\Party\ProvidesPartyOptions;
use App\Livewire\Shared\ActsForUser;
use App\Livewire\Shared\ThrottlesCreation;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\App;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The form of a corrective document (PRD issued documents, 4.3): the current state of the invoice with a quantity
 * to change or cancel on each line, added lines, the customer and the reason. The totals are computed on the server
 * by the same rules as at issue.
 */
final class CorrectiveDocumentForm extends Component
{
    use ActsForUser;
    use EditsPartyDetails;
    use ProvidesPartyOptions;
    use ThrottlesCreation;

    // The regex refuses forms such as ".5" that "numeric" accepts but the conversion to Quantity and Money does not
    private const QUANTITY_RULES = [
        'required',
        'numeric',
        'regex:/^-?\d{1,7}(\.\d{1,3})?$/',
        'between:-99999.999,99999.999',
    ];

    #[Locked]
    public int $invoiceId;

    #[Locked]
    public ?int $documentId = null;

    public string $reason = '';

    public bool $reloadBusiness = false;

    public PartyDetailsForm $party;

    /** @var array<int, string> The quantity of each line of the current state the form started from, by line id */
    #[Locked]
    public array $basis = [];

    /** @var array<int, string> The quantity of each line of the current state after this correction, by line id */
    public array $quantities = [];

    /** @var list<array{name: string, quantity: string, unit: string, price: string, tax_rate: string}> */
    public array $addedLines = [];

    public ?string $errorMessage = null;

    private InvoiceDetailPresenter $presenter;

    /** Livewire calls it through the container before every request of the component. */
    public function boot(InvoiceDetailPresenter $presenter): void
    {
        $this->presenter = $presenter;
    }

    public function mount(?int $invoiceId = null, ?int $documentId = null): void
    {
        if ($documentId === null) {
            $this->requireAllowed(GetCorrectiveDocumentCreateForm::class);
            abort_if($invoiceId === null, 404);
            $this->invoiceId = $invoiceId;
            $form = $this->form();
            $this->party->fillFromProfile($form->invoice->parties->customer->toProfile());
            $this->startFrom($form);

            return;
        }

        $this->requireAllowed(GetCorrectiveDocumentForEdit::class);
        $this->documentId = $documentId;
        $form = $this->runUseCase(
            new GetCorrectiveDocumentForEdit(
                $this->userId(),
                CorrectiveDocumentId::fromInt($documentId),
            ),
        );
        $draft = $form->draft;
        abort_if($draft === null, 404);
        $this->invoiceId = $form->invoice->id->value;
        $this->reason = $draft->reason;
        $this->party->fillFromProfile($draft->parties->customer->toProfile());
        foreach ($draft->lines as $line) {
            if ($line->correctedLineId === null) {
                $this->addedLines[] = [
                    'name' => $line->line->name,
                    'quantity' => $line->line->quantity,
                    'unit' => $line->line->unit->value,
                    'price' => $line->line->price->amount,
                    'tax_rate' => $line->line->taxRate,
                ];
            }
        }
        $this->startFrom($form);
    }

    public function cancelLine(int $lineId): void
    {
        $this->requireAllowed($this->saveUseCase());
        $this->quantities[$lineId] = '0';
    }

    public function restoreLine(int $lineId): void
    {
        $this->requireAllowed($this->saveUseCase());
        $form = $this->form();
        foreach ($form->state->lines() as $line) {
            if ($line->line->id->value === $lineId) {
                $this->quantities[$lineId] = $line->quantity->decimal();
            }
        }
    }

    public function addLine(): void
    {
        $this->requireAllowed($this->saveUseCase());
        $this->addedLines[] = [
            'name' => '',
            'quantity' => '1',
            'unit' => Unit::PIECES->value,
            'price' => '0',
            'tax_rate' => '0',
        ];
    }

    public function removeLine(int $index): void
    {
        $this->requireAllowed($this->saveUseCase());
        unset($this->addedLines[$index]);
        $this->addedLines = array_values($this->addedLines);
    }

    /** The supplier gets the business's current data instead of the copy on the invoice. */
    public function reloadBusinessData(): void
    {
        $this->requireAllowed($this->saveUseCase());
        $this->reloadBusiness = true;
    }

    public function save(): void
    {
        $this->requireAllowed($this->saveUseCase());
        $creating = $this->documentId === null;
        $this->errorMessage = null;
        $form = $this->form();
        $this->validate(
            $this->lineRules($form),
        );
        $this->party->validate();

        if ($creating) {
            $this->errorMessage = $this->creationThrottled();
            if ($this->errorMessage !== null) {
                return;
            }
        }

        $customer = DocumentPartyDTO::fromProfile($this->party->profile());
        $quantities = $this->changedQuantities($form->state);
        $addedLines = $this->addedLineData($form);
        try {
            if ($creating) {
                $document = $this->runUseCase(
                    new CreateCorrectiveDocument(
                        $this->userId(),
                        InvoiceId::fromInt($this->invoiceId),
                        trim($this->reason),
                        $customer,
                        $this->reloadBusiness,
                        $this->basis,
                        $quantities,
                        $addedLines,
                    ),
                );
            } else {
                $document = $this->runUseCase(
                    new UpdateCorrectiveDocument(
                        $this->userId(),
                        CorrectiveDocumentId::fromInt((int) $this->documentId),
                        trim($this->reason),
                        $customer,
                        $this->reloadBusiness,
                        $this->basis,
                        $quantities,
                        $addedLines,
                    ),
                );
            }
        } catch (CorrectionBelowZeroException $e) {
            $this->addError(
                'quantities.' . $e->lineId->value,
                __('corrective_documents.validation.below_zero'),
            );

            return;
        } catch (CurrentStateChangedException) {
            $this->startFrom($this->form());
            $this->errorMessage = __('corrective_documents.messages.state_changed');

            return;
        } catch (NonPayerVatRateException) {
            $this->addError(
                'addedLines',
                __('invoices.validation.non_payer_vat_rate'),
            );

            return;
        }

        $session = session();
        $session->flash(
            'success',
            __(
                $creating ? 'corrective_documents.messages.created' : 'corrective_documents.messages.updated',
            ),
        );
        $this->redirectRoute(
            'frontend.corrective-documents.show',
            [
                'locale' => App::getLocale(),
                'document' => $document->id->value,
            ],
        );
    }

    public function render(): View
    {
        $form = $this->form();
        $statuses = [];
        foreach ($form->state->lines() as $line) {
            $statuses[$line->line->id->value] = $this->lineStatus(
                $line->quantity,
                $this->quantities[$line->line->id->value] ?? null,
            );
        }

        $difference = $this->previewDifference($form);

        return view(
            'livewire.invoice.corrective-document-form',
            [
                'form' => $form,
                'vatPayer' => $this->vatPayer($form),
                'statuses' => $statuses,
                'difference' => $difference,
                'newTotal' => $difference?->add($form->state->total),
                'countries' => $this->countryOptions(),
                'units' => Unit::cases(),
                'presenter' => $this->presenter,
                'locale' => App::getLocale(),
            ],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function lineRules(CorrectiveDocumentFormDTO $form): array
    {
        $rates = ['0'];
        if ($this->vatPayer($form)) {
            foreach ($form->taxRates as $rate) {
                $rates[] = $this->normalizedRate($rate);
            }
        }
        $rateRule = function (
            string $attribute,
            mixed $value,
            Closure $fail,
        ) use ($rates): void {
            if (
                !in_array(
                    $this->normalizedRate((string) $value),
                    $rates,
                    true,
                )
            ) {
                $fail(
                    __('validation.in'),
                );
            }
        };

        return [
            'reason' => [
                'required',
                'string',
                'max:255',
            ],
            'quantities' => ['array'],
            'quantities.*' => self::QUANTITY_RULES,
            'addedLines' => [
                'array',
                'list',
                'max:500',
            ],
            'addedLines.*.name' => [
                'required',
                'string',
                'max:255',
            ],
            'addedLines.*.quantity' => [...self::QUANTITY_RULES, 'not_in:0'],
            'addedLines.*.unit' => ['required', Rule::enum(Unit::class)],
            'addedLines.*.price' => [
                'required',
                'numeric',
                new AmountRule,
                'max:99999999.99',
            ],
            'addedLines.*.tax_rate' => [
                'required',
                'numeric',
                $rateRule,
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'reason' => __('corrective_documents.fields.reason'),
            'quantities.*' => __('corrective_documents.fields.item_quantity'),
            'addedLines.*.name' => __('corrective_documents.fields.item_name'),
            'addedLines.*.quantity' => __('corrective_documents.fields.item_quantity'),
            'addedLines.*.unit' => __('corrective_documents.fields.item_unit'),
            'addedLines.*.price' => __('corrective_documents.fields.item_price'),
            'addedLines.*.tax_rate' => __('corrective_documents.fields.item_tax_rate'),
        ];
    }

    /** The quantities start from the invoice's current state, after the differences of the draft being edited. */
    private function startFrom(CorrectiveDocumentFormDTO $form): void
    {
        $this->basis = $form->state->quantitiesAfter([]);
        $this->quantities = $form->state->quantitiesAfter($form->draft->lines ?? []);
    }

    /** @return class-string<CreateCorrectiveDocument|UpdateCorrectiveDocument> */
    private function saveUseCase(): string
    {
        return $this->documentId === null ? CreateCorrectiveDocument::class : UpdateCorrectiveDocument::class;
    }

    private function form(): CorrectiveDocumentFormDTO
    {
        if ($this->documentId === null) {
            return $this->runUseCase(
                new GetCorrectiveDocumentCreateForm(
                    $this->userId(),
                    InvoiceId::fromInt($this->invoiceId),
                ),
            );
        }

        return $this->runUseCase(
            new GetCorrectiveDocumentForEdit(
                $this->userId(),
                CorrectiveDocumentId::fromInt($this->documentId),
            ),
        );
    }

    /** The VAT payer flag of the invoice, which the corrective document keeps (D-050, point 12). */
    private function vatPayer(CorrectiveDocumentFormDTO $form): bool
    {
        return $form->invoice->issue?->vatPayer ?? false;
    }

    /**
     * The entered quantities that differ from the current state; an unparsable one is left to validation.
     *
     * @return array<int, string>
     */
    private function changedQuantities(InvoiceCurrentState $state): array
    {
        $changed = [];
        foreach ($state->lines() as $line) {
            $lineId = $line->line->id->value;
            $entered = $this->quantity($this->quantities[$lineId] ?? null);
            if ($entered !== null && $entered->thousandths !== $line->quantity->thousandths) {
                $changed[$lineId] = $entered->decimal();
            }
        }

        return $changed;
    }

    /**
     * @return list<CorrectiveLineWriteData>
     */
    private function addedLineData(CorrectiveDocumentFormDTO $form): array
    {
        $currency = $form->invoice->totalAmount->currency;
        $lines = [];
        foreach ($this->addedLines as $line) {
            $quantity = $this->quantity($line['quantity']);
            $price = trim($line['price']);
            if (
                $quantity === null
                || $quantity->isZero()
                || preg_match(AmountRule::PATTERN, $price) !== 1
                || trim($line['name']) === ''
            ) {
                continue;
            }
            $lines[] = new CorrectiveLineWriteData(
                name: trim($line['name']),
                quantity: $quantity->decimal(),
                unit: Unit::tryFrom($line['unit']) ?? Unit::PIECES,
                price: Money::fromString($price, $currency),
                taxRate: is_numeric($line['tax_rate']) ? $line['tax_rate'] : '0',
            );
        }

        return $lines;
    }

    /** The difference of the entered lines, null while an entry makes it impossible. */
    private function previewDifference(CorrectiveDocumentFormDTO $form): ?Money
    {
        try {
            $lines = [
                ...$form->state->differences(
                    $this->changedQuantities($form->state),
                ),
                ...$this->addedLineData($form),
            ];
            $totals = InvoiceTotals::fromLines(
                $form->invoice->totalAmount->currency,
                $lines,
            );
        } catch (CorrectionBelowZeroException) {
            return null;
        }

        return $totals->total();
    }

    /** Cancelled, changed or unchanged, which the form highlights in its own colour. */
    private function lineStatus(Quantity $current, ?string $entered): string
    {
        $quantity = $this->quantity($entered);
        if ($quantity === null || $quantity->thousandths === $current->thousandths) {
            return 'unchanged';
        }

        return $quantity->isZero() ? 'cancelled' : 'changed';
    }

    /** "21.00" and "21" are one rate. */
    private function normalizedRate(string $rate): string
    {
        if (!str_contains($rate, '.')) {
            return $rate;
        }
        $rate = rtrim($rate, '0');

        return rtrim($rate, '.');
    }

    private function quantity(?string $value): ?Quantity
    {
        $value = trim((string) $value);
        // Quantity refuses more digits; validation reports them, the preview skips them
        if (!is_numeric($value) || !preg_match('/^-?\d{1,7}(\.\d{1,3})?$/', $value)) {
            return null;
        }

        return Quantity::fromString($value);
    }
}
