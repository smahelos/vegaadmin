<?php

declare(strict_types=1);

namespace Tests\Feature\Livewire\Invoice;

use App\Livewire\Invoice\CorrectiveDocumentForm;
use App\Livewire\Invoice\IssueCorrectiveDocumentDialog;
use App\Models\Business;
use App\Models\CorrectiveDocument;
use App\Models\IssuedDocument;
use App\Models\IssuedDocumentLine;
use App\Models\User;
use Illuminate\Support\Facades\App;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsIssuedInvoices;
use Tests\Support\BuildsParties;
use Tests\Support\RunsUseCases;
use Tests\TestCase;

/**
 * The corrective document form and its issue dialog (PRD issued documents, 4.3; A18, A22).
 */
final class CorrectiveDocumentFormTest extends TestCase
{
    use BuildsIssuedInvoices;
    use BuildsParties;
    use RunsUseCases;

    private User $user;

    private Business $business;

    protected function setUp(): void
    {
        parent::setUp();

        App::setLocale('cs');
        $this->user = $this->frontendUser();
        $businessFactory = Business::factory();
        $this->business = $businessFactory->create(
            [
                'user_id' => $this->user->id,
                'is_vat_payer' => true,
            ],
        );
    }

    #[Test]
    public function cancelling_and_changing_lines_highlights_them_and_updates_the_totals(): void
    {
        $invoice = $this->invoice();
        [$consulting, $travel] = $this->lineIds($invoice->id);
        $this->actingAs($this->user, 'web');

        $component = Livewire::test(
            CorrectiveDocumentForm::class,
            ['invoiceId' => $invoice->id],
        );
        $component->assertSet('quantities', [$consulting => '2.000', $travel => '1.000']);
        $component->assertSee('CZK 302,50');

        $component->call('cancelLine', $travel);
        $component->assertSet('quantities.' . $travel, '0');
        $component->assertSee(
            __('corrective_documents.statuses.cancelled'),
        );
        // The difference is the travel with VAT, the new state the rest
        $component->assertSee('-CZK 60,50');
        $component->assertSee('CZK 242,00');

        $component->set('quantities.' . $consulting, '3');
        $component->assertSee(
            __('corrective_documents.statuses.changed'),
        );
        $component->assertSee('CZK 60,50');
        $component->assertDontSee('-CZK 60,50');

        // A quantity of 0 typed in marks the line cancelled too
        $component->call('restoreLine', $travel);
        $component->set('quantities.' . $travel, '0');
        $component->assertSee(
            __('corrective_documents.statuses.cancelled'),
        );
    }

    #[Test]
    public function a_quantity_below_zero_is_refused_on_its_line(): void
    {
        $invoice = $this->invoice();
        [$consulting] = $this->lineIds($invoice->id);
        $this->actingAs($this->user, 'web');

        $component = Livewire::test(
            CorrectiveDocumentForm::class,
            ['invoiceId' => $invoice->id],
        );
        $component->set('reason', 'Vrácení zboží');
        $component->set('quantities.' . $consulting, '-1');
        $component->call('save');

        $component->assertHasErrors('quantities.' . $consulting);
        $this->assertSame(0, CorrectiveDocument::count());
    }

    #[Test]
    public function saving_creates_a_draft_with_the_differences_and_an_added_line(): void
    {
        $invoice = $this->invoice();
        [, $travel] = $this->lineIds($invoice->id);
        $this->actingAs($this->user, 'web');

        $component = Livewire::test(
            CorrectiveDocumentForm::class,
            ['invoiceId' => $invoice->id],
        );
        $component->set('reason', 'Sleva a vrácení');
        $component->call('cancelLine', $travel);
        $component->call('addLine');
        $component->set('addedLines.0.name', 'Sleva');
        $component->set('addedLines.0.quantity', '-1');
        $component->set('addedLines.0.price', '10');
        $component->set('addedLines.0.tax_rate', '21');
        $component->call('save');

        $component->assertHasNoErrors();
        $correction = CorrectiveDocument::sole();
        $component->assertRedirect(
            route('frontend.corrective-documents.show', ['locale' => 'cs', 'document' => $correction->document_id]),
        );
        $this->assertSame($invoice->id, $correction->invoice_id);
        $this->assertSame('Sleva a vrácení', $correction->reason);
        // -50 - 10, with 21 % VAT
        $this->assertSame(
            '-72.60',
            IssuedDocument::findOrFail($correction->document_id)->total,
        );
    }

    #[Test]
    public function an_added_line_in_a_number_format_the_conversion_refuses_is_reported_not_dropped(): void
    {
        $invoice = $this->invoice();
        $this->actingAs($this->user, 'web');

        $component = Livewire::test(
            CorrectiveDocumentForm::class,
            ['invoiceId' => $invoice->id],
        );
        $component->set('reason', 'Doúčtování');
        $component->call('addLine');
        $component->set('addedLines.0.name', 'Doprava');
        $component->set('addedLines.0.quantity', '.5');
        $component->set('addedLines.0.price', '.50');
        $component->call('save');

        $component->assertHasErrors(['addedLines.0.quantity', 'addedLines.0.price']);
        $this->assertSame(0, CorrectiveDocument::count());
    }

    #[Test]
    public function the_issue_dialog_of_a_correction_replacing_every_line_does_not_announce_a_cancellation(): void
    {
        $invoice = $this->invoice();
        [$consulting, $travel] = $this->lineIds($invoice->id);
        $this->actingAs($this->user, 'web');
        $form = Livewire::test(
            CorrectiveDocumentForm::class,
            ['invoiceId' => $invoice->id],
        );
        $form->set('reason', 'Náhrada položek');
        $form->call('cancelLine', $consulting);
        $form->call('cancelLine', $travel);
        $form->call('addLine');
        $form->set('addedLines.0.name', 'Konzultace senior');
        $form->set('addedLines.0.price', '150');
        $form->set('addedLines.0.tax_rate', '21');
        $form->call('save');
        $form->assertHasNoErrors();

        $dialog = Livewire::test(
            IssueCorrectiveDocumentDialog::class,
            ['documentId' => CorrectiveDocument::sole()->document_id],
        );
        $dialog->call('show');

        $dialog->assertSet('open', true);
        $dialog->assertDontSee(
            __('corrective_documents.messages.cancels_invoice'),
        );
    }

    #[Test]
    public function editing_a_draft_starts_from_its_differences(): void
    {
        $invoice = $this->invoice();
        [$consulting, $travel] = $this->lineIds($invoice->id);
        $this->actingAs($this->user, 'web');
        $create = Livewire::test(
            CorrectiveDocumentForm::class,
            ['invoiceId' => $invoice->id],
        );
        $create->set('reason', 'Vrácení zboží');
        $create->call('cancelLine', $travel);
        $create->call('save');
        $correction = CorrectiveDocument::sole();

        $edit = Livewire::test(
            CorrectiveDocumentForm::class,
            ['documentId' => $correction->document_id],
        );

        $edit->assertSet('reason', 'Vrácení zboží');
        $edit->assertSet('quantities', [$consulting => '2.000', $travel => '0.000']);
    }

    #[Test]
    public function a_draft_overtaken_by_an_issued_correction_opens_as_saved_and_saving_reports_the_line(): void
    {
        $invoice = $this->invoice();
        [$consulting, $travel] = $this->lineIds($invoice->id);
        $issued = $this->correctionDraftOf($this->user, $invoice);
        $draft = $this->correctionDraftOf($this->user, $invoice);
        $this->issueCorrection(
            $this->user,
            $issued,
            '20260002',
        );
        $this->actingAs($this->user, 'web');

        $component = Livewire::test(
            CorrectiveDocumentForm::class,
            ['documentId' => $draft->id->value],
        );
        $component->assertSet('quantities', [$consulting => '-2.000', $travel => '1.000']);
        $component->call('save');

        $component->assertHasErrors('quantities.' . $consulting);
    }

    #[Test]
    public function the_issue_dialog_of_a_draft_overtaken_by_an_issued_correction_returns_to_the_detail(): void
    {
        $invoice = $this->invoice();
        $issued = $this->correctionDraftOf($this->user, $invoice);
        $draft = $this->correctionDraftOf($this->user, $invoice);
        $this->issueCorrection(
            $this->user,
            $issued,
            '20260002',
        );
        $this->actingAs($this->user, 'web');

        $component = Livewire::test(
            IssueCorrectiveDocumentDialog::class,
            ['documentId' => $draft->id->value],
        );
        $component->call('show');

        $component->assertSet('open', false);
        $component->assertRedirect(
            route('frontend.corrective-documents.show', ['locale' => 'cs', 'document' => $draft->id->value]),
        );
    }

    #[Test]
    public function neither_date_of_the_correction_may_precede_the_invoice(): void
    {
        $component = $this->dialogOfDraft();
        // The invoice was issued on 2026-03-10
        $error = __('corrective_documents.validation.before_invoice', ['date' => '10. 3. 2026']);

        $component->set('issueDate', '2026-03-09');
        $component->call('issue');
        $component->assertHasErrors(['issueDate' => $error]);

        $component->set('issueDate', '2026-03-10');
        $component->set('correctionDate', '2026-03-09');
        $component->call('issue');
        $component->assertHasErrors(['correctionDate' => $error]);
        $component->assertHasNoErrors('issueDate');

        $this->assertNull(
            IssuedDocument::findOrFail(CorrectiveDocument::sole()->document_id)->issued_at,
        );
    }

    #[Test]
    public function a_payers_issue_dialog_shows_the_delivery_deadline_from_the_day_of_the_correction(): void
    {
        $component = $this->dialogOfDraft();

        $component->set('issueDate', '2026-05-04');
        $component->assertSee(
            __('corrective_documents.hints.delivery_deadline', ['date' => '19. 5. 2026']),
        );
        $component->set('correctionDate', '2026-05-01');
        $component->assertSee(
            __('corrective_documents.hints.delivery_deadline', ['date' => '16. 5. 2026']),
        );
    }

    #[Test]
    public function a_non_payers_issue_dialog_has_no_delivery_deadline(): void
    {
        $this->business->update(['is_vat_payer' => false]);

        $component = $this->dialogOfDraft('0');

        $component->assertDontSeeHtml('data-test="delivery-deadline"');
    }

    #[Test]
    public function the_issue_dialog_says_when_the_correction_cancels_the_whole_invoice(): void
    {
        $component = $this->dialogOfDraft('21', true);

        $component->assertSee(
            __('corrective_documents.messages.cancels_invoice'),
        );
        $component->call('issue');

        $component->assertHasNoErrors();
        $this->assertNotNull(
            IssuedDocument::findOrFail(CorrectiveDocument::sole()->document_id)->issued_at,
        );
    }

    #[Test]
    public function the_issue_dialog_of_a_correction_after_a_cancellation_does_not_announce_another_one(): void
    {
        $cancellation = $this->dialogOfDraft('21', true);
        $cancellation->call('issue');
        $cancellation->assertHasNoErrors();
        $invoiceId = CorrectiveDocument::sole()->invoice_id;
        $form = Livewire::test(
            CorrectiveDocumentForm::class,
            ['invoiceId' => $invoiceId],
        );
        $form->set('reason', 'Oprava adresy odběratele');
        $form->call('save');
        $form->assertHasNoErrors();
        $documentQuery = CorrectiveDocument::where('invoice_id', $invoiceId);
        $documentQuery->orderByDesc('document_id');

        $dialog = Livewire::test(
            IssueCorrectiveDocumentDialog::class,
            ['documentId' => $documentQuery->value('document_id')],
        );
        $dialog->call('show');

        $dialog->assertSet('open', true);
        $dialog->assertDontSee(
            __('corrective_documents.messages.cancels_invoice'),
        );
    }

    #[Test]
    public function a_form_opened_before_another_correction_was_issued_saves_nothing_and_shows_the_current_state(): void
    {
        $invoice = $this->invoice();
        [$consulting, $travel] = $this->lineIds($invoice->id);
        $this->actingAs($this->user, 'web');
        $stale = Livewire::test(
            CorrectiveDocumentForm::class,
            ['invoiceId' => $invoice->id],
        );
        $return = Livewire::test(
            CorrectiveDocumentForm::class,
            ['invoiceId' => $invoice->id],
        );
        $return->set('reason', 'Vrácení zboží');
        $return->set('quantities.' . $consulting, '1');
        $return->call('save');
        $return->assertHasNoErrors();
        $dialog = Livewire::test(
            IssueCorrectiveDocumentDialog::class,
            ['documentId' => CorrectiveDocument::sole()->document_id],
        );
        $dialog->call('show');
        $dialog->call('issue');
        $dialog->assertHasNoErrors();

        // The untouched consulting line still shows 2 here, which would add back the returned unit
        $stale->set('reason', 'Zrušení cestovného');
        $stale->call('cancelLine', $travel);
        $stale->call('save');

        $stale->assertSet(
            'errorMessage',
            __('corrective_documents.messages.state_changed'),
        );
        $stale->assertSet('quantities.' . $consulting, '1.000');
        $stale->assertSet('quantities.' . $travel, '1.000');
        $this->assertSame(1, CorrectiveDocument::count());
        $stale->call('cancelLine', $travel);
        $stale->call('save');
        $stale->assertHasNoErrors();
        $this->assertSame(2, CorrectiveDocument::count());
    }

    private function dialogOfDraft(string $rate = '21', bool $cancelAll = false): mixed
    {
        $invoice = $this->issuedInvoiceOf(
            $this->user,
            $this->business,
            [[
                'Konzultace',
                '2',
                '100',
                $rate,
            ]],
        );
        [$consulting] = $this->lineIds($invoice->id);
        $this->actingAs($this->user, 'web');
        $form = Livewire::test(
            CorrectiveDocumentForm::class,
            ['invoiceId' => $invoice->id],
        );
        $form->set('reason', 'Vrácení zboží');
        $form->set('quantities.' . $consulting, $cancelAll ? '0' : '1');
        $form->call('save');
        $form->assertHasNoErrors();

        $dialog = Livewire::test(
            IssueCorrectiveDocumentDialog::class,
            ['documentId' => CorrectiveDocument::sole()->document_id],
        );
        $dialog->call('show');

        return $dialog;
    }

    private function invoice(): IssuedDocument
    {
        return $this->issuedInvoiceOf(
            $this->user,
            $this->business,
            [
                [
                    'Konzultace',
                    '2',
                    '100',
                    '21',
                ],
                [
                    'Cestovné',
                    '1',
                    '50',
                    '21',
                ],
            ],
        );
    }

    /**
     * @return list<int>
     */
    private function lineIds(int $documentId): array
    {
        $lineQuery = IssuedDocumentLine::where('document_id', $documentId);
        $lineQuery->orderBy('id');

        $ids = $lineQuery->pluck('id');

        return $ids->all();
    }
}
