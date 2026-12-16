<?php

declare(strict_types=1);

namespace Tests\Feature\Livewire\ReceivedDocument;

use App\Domain\Party\ValueObjects\ContactId;
use App\Domain\ReceivedDocument\DTO\ReceivedDocumentDTO;
use App\Domain\User\Enums\LimitedEntity;
use App\Livewire\ReceivedDocument\ReceivedDocumentForm;
use App\Models\Address;
use App\Models\Business;
use App\Models\Contact;
use App\Models\ReceivedDocument;
use App\Models\ReceivedDocumentCategory;
use App\Models\User;
use DateTimeImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AssertsLivewireComponent;
use Tests\Support\BuildsInvoiceInput;
use Tests\Support\BuildsParties;
use Tests\Support\BuildsReceivedDocuments;
use Tests\Support\RunsUseCases;
use Tests\TestCase;

/** The form that creates and edits a received document (PRD_RECEIVED_DOCUMENTS section 4, A01–A03, A05–A10). */
final class ReceivedDocumentFormTest extends TestCase
{
    use AssertsLivewireComponent;
    use BuildsInvoiceInput;
    use BuildsParties;
    use BuildsReceivedDocuments;
    use RunsUseCases;

    protected function setUp(): void
    {
        parent::setUp();
        URL::defaults(['locale' => 'cs']);
        Storage::fake('documents');
        Storage::fake('public');
    }

    #[Test]
    public function a_guest_is_sent_to_the_login(): void
    {
        $document = $this->storedDocument($this->frontendUser());
        $httpResponse = $this->get(
            route('frontend.received-documents.create'),
        );
        $httpResponse->assertRedirect('/login');
        $httpResponse = $this->get(
            route('frontend.received-documents.edit', ['document' => $document->id->value]),
        );
        $httpResponse->assertRedirect('/login');
    }

    #[Test]
    public function a_user_without_the_permissions_is_forbidden(): void
    {
        $userFactory = User::factory();
        $user = $userFactory->create();
        $receivedDocumentFactory = ReceivedDocument::factory();
        $receivedDocument = $receivedDocumentFactory->create(['user_id' => $user->id]);
        $this->actingAs($user);

        $httpResponse = $this->get(
            route('frontend.received-documents.create'),
        );
        $httpResponse->assertForbidden();
        $httpResponse = $this->get(
            route('frontend.received-documents.edit', ['document' => $receivedDocument->id]),
        );
        $httpResponse->assertForbidden();
    }

    #[Test]
    public function another_users_document_is_not_found(): void
    {
        $document = $this->storedDocument($this->frontendUser());
        $this->actingAs($this->frontendUser());

        $httpResponse = $this->get(
            route('frontend.received-documents.edit', ['document' => $document->id->value]),
        );

        $httpResponse->assertNotFound();
    }

    #[Test]
    public function the_owner_opens_the_create_and_edit_forms(): void
    {
        $owner = $this->frontendUser();
        $document = $this->storedDocument($owner);
        $this->actingAs($owner);

        $response = $this->get(
            route('frontend.received-documents.create'),
        );
        $response->assertOk();
        $this->assertSeesLivewire($response, 'received-document.received-document-form');
        $response = $this->get(
            route('frontend.received-documents.edit', ['document' => $document->id->value]),
        );
        $response->assertOk();
        $this->assertSeesLivewire($response, 'received-document.received-document-form');
    }

    #[Test]
    public function a_new_document_starts_as_a_received_invoice(): void
    {
        $component = $this->form(
            $this->frontendUser(),
            null,
        );

        $component->assertSet('details.type', 'received_invoice');
    }

    #[Test]
    public function cancelling_the_supplier_dialog_restores_its_values(): void
    {
        $owner = $this->frontendUser();
        $component = $this->otherExpenseForm($owner);
        $component->call('editParty', 'counterparty');
        $component->assertSet('editingParty', 'counterparty');

        $component->set('counterparty.name', '');
        $component->call('cancelParty');

        $component->assertSet('editingParty', null);
        $component->assertSet('counterparty.name', 'Dodavatel s.r.o.');
    }

    #[Test]
    public function the_supplier_dialog_closes_only_with_valid_fields(): void
    {
        $owner = $this->frontendUser();
        $component = $this->otherExpenseForm($owner);
        $component->call('editParty', 'counterparty');

        $component->set('counterparty.name', '');
        $component->call('applyParty');
        $component->assertHasErrors(['counterparty.name']);
        $component->assertSet('editingParty', 'counterparty');

        $component->set('counterparty.name', 'Jiný dodavatel s.r.o.');
        $component->call('applyParty');
        $component->assertHasNoErrors();
        $component->assertSet('editingParty', null);
        $component->assertSet('counterparty.name', 'Jiný dodavatel s.r.o.');
    }

    #[Test]
    public function a_one_off_account_is_stored_with_the_document(): void
    {
        $owner = $this->frontendUser();
        $component = $this->otherExpenseForm($owner);
        $component->call('editParty', 'account');
        $component->set('account.iban', 'CZ6508000000192000145399');
        $component->call('applyParty');
        $component->assertSet('editingParty', null);

        $component->call('save');

        $component->assertHasNoErrors();
        $this->assertDatabaseHas(
            'received_documents',
            [
                'user_id' => $owner->id,
                'account_iban' => 'CZ6508000000192000145399',
            ],
        );
    }

    #[Test]
    public function a_one_off_account_stays_after_the_supplier_is_saved_to_the_contacts(): void
    {
        $owner = $this->frontendUser();
        $business = $this->businessOf($owner);
        $component = $this->otherExpenseForm($owner);
        $component->set('account.iban', 'CZ6508000000192000145399');
        $component->set('saveToContacts', true);
        $component->call('save');
        $component->assertHasNoErrors();
        $documentQuery = ReceivedDocument::where('user_id', $owner->id);
        $document = $documentQuery->sole();

        $edit = $this->form(
            $owner,
            null,
            $document->id,
        );
        $edit->assertSet('bankAccountId', null);
        $edit->set('details.note', 'Changed');
        $edit->call('save');

        $edit->assertHasNoErrors();
        $this->assertDatabaseHas(
            'received_documents',
            [
                'id' => $document->id,
                'contact_id' => $document->contact_id,
                'account_iban' => 'CZ6508000000192000145399',
            ],
        );
    }

    #[Test]
    public function a_one_off_account_is_stored_with_a_contact_when_none_of_its_accounts_is_selected(): void
    {
        $owner = $this->frontendUser();
        $contact = $this->contactOf($owner);
        $component = $this->otherExpenseForm($owner);
        $component->call('selectContact', $contact->id);
        $component->set('bankAccountId', '');
        $component->set('account.iban', 'CZ6508000000192000145399');

        $component->call('save');

        $component->assertHasNoErrors();
        $this->assertDatabaseHas(
            'received_documents',
            [
                'user_id' => $owner->id,
                'contact_id' => $contact->id,
                'account_iban' => 'CZ6508000000192000145399',
            ],
        );
    }

    #[Test]
    public function linking_an_existing_contact_keeps_the_entered_supplier(): void
    {
        $owner = $this->frontendUser();
        $contact = $this->contactOf($owner);
        $component = $this->otherExpenseForm($owner);
        $component->set('counterparty.companyNumber', $contact->company_number);
        $component->set('saveToContacts', true);
        $component->call('linkContact', $contact->id);

        $component->call('save');

        $component->assertHasNoErrors();
        $this->assertDatabaseHas(
            'received_documents',
            [
                'user_id' => $owner->id,
                'contact_id' => $contact->id,
                'supplier_name' => 'Dodavatel s.r.o.',
                'supplier_street' => 'Hlavní 1',
            ],
        );
    }

    #[Test]
    public function editing_shows_the_stored_customer_of_the_same_business(): void
    {
        $owner = $this->frontendUser();
        $business = $this->businessOf($owner);
        $document = $this->createReceivedDocument(
            $owner,
            $this->receivedDocumentData(
                $business,
                $this->otherExpense($owner),
            ),
        );
        $storedName = $business->name;
        $business->update(['name' => 'Renamed ' . uniqid()]);

        $component = $this->form(
            $owner,
            null,
            $document->id->value,
        );

        // The business select lists the current name; only the summary has the stored one
        $component->assertSee($storedName);
    }

    #[Test]
    public function a_failed_save_opens_the_dialog_of_the_invalid_account(): void
    {
        $owner = $this->frontendUser();
        $component = $this->otherExpenseForm($owner);
        $component->set('account.number', 'not a number');

        $component->call('save');

        $component->assertHasErrors();
        $component->assertSet('editingParty', 'account');
        $this->assertDatabaseCount('received_documents', 0);
    }

    #[Test]
    public function an_unknown_dialog_is_not_opened(): void
    {
        $component = $this->form(
            $this->frontendUser(),
            null,
        );

        $component->call('editParty', 'details');

        $component->assertSet('editingParty', null);
    }

    #[Test]
    public function a_received_invoice_with_vat_is_created_from_its_vat_summary_and_one_line(): void
    {
        $owner = $this->frontendUser();
        $business = $this->businessOf($owner);
        $component = $this->form($owner, $business);
        $component->set('details.type', 'received_invoice');
        $this->fillTaxDocument($component, 'FV-2026-7');
        $component->set('details.supplierVatPayer', true);
        $component->set('details.receivedDate', '2026-03-05');
        $component->set('details.vatLines.0.rate', '21');
        $component->set('details.vatLines.0.base', '1000.00');
        $component->set('details.vatLines.0.vat', '210.00');
        $this->fillLine($component, $owner);

        $component->call('save');

        $component->assertHasNoErrors();
        $receivedDocumentQuery = ReceivedDocument::where('number', 'FV-2026-7');
        $stored = $receivedDocumentQuery->sole();
        $component->assertRedirect(
            route('frontend.received-documents.show', ['document' => $stored->id]),
        );
        $this->assertSame($business->id, $stored->business_id);
        $this->assertSame('1210.00', $stored->total);
        $this->assertDatabaseHas(
            'received_document_lines',
            [
                'document_id' => $stored->id,
                'rate' => '21.00',
                'amount' => '1000.00',
            ],
        );
    }

    #[Test]
    public function a_receipt_computes_the_base_and_vat_of_a_rate_from_its_total(): void
    {
        $owner = $this->frontendUser();
        $component = $this->form(
            $owner,
            $this->businessOf($owner),
        );
        $component->set('details.type', 'receipt');
        $this->fillTaxDocument($component, 'UC-1');
        $component->set('details.supplierVatPayer', true);
        $component->set('details.receivedDate', '2026-03-02');
        $component->set('details.vatLines.0.rate', '21');

        $component->set('details.vatLines.0.total', '121.00');

        $component->assertSet('details.vatLines.0.base', '100');
        $component->assertSet('details.vatLines.0.vat', '21');
        $component->assertSet('details.lines.0.amount', '100');
        $this->fillLine($component, $owner);
        $component->call('save');
        $component->assertHasNoErrors();
        $this->assertDatabaseHas(
            'received_documents',
            [
                'number' => 'UC-1',
                'type' => 'receipt',
                'total' => '121.00',
            ],
        );
    }

    #[Test]
    public function a_malformed_receipt_total_is_an_error_of_the_total(): void
    {
        $owner = $this->frontendUser();
        $component = $this->form(
            $owner,
            $this->businessOf($owner),
        );
        $component->set('details.type', 'receipt');
        $this->fillTaxDocument($component, 'UC-2');
        $component->set('details.supplierVatPayer', true);
        $component->set('details.receivedDate', '2026-03-02');
        $component->set('details.vatLines.0.total', '121.00');
        $this->fillLine($component, $owner);

        $component->set('details.vatLines.0.total', '.50');
        $component->call('save');

        $component->assertHasErrors(['details.vatLines.0.total']);
        $this->assertDatabaseMissing('received_documents', ['number' => 'UC-2']);
    }

    #[Test]
    public function an_other_expense_stores_its_date_and_total_and_leaves_the_tax_fields_out(): void
    {
        $owner = $this->frontendUser();
        $component = $this->form(
            $owner,
            $this->businessOf($owner),
        );
        $component->set('details.type', 'received_invoice');
        $component->set('details.number', 'FV-LEFT-OUT');
        $component->set('details.type', 'other_expense');
        $component->set('details.expenseDate', '2026-03-10');
        $component->set('details.total', '50.00');
        $this->fillSupplier($component);
        $this->fillLine($component, $owner);

        $component->assertSet('details.lines.0.amount', '50.00');
        $component->call('save');

        $component->assertHasNoErrors();
        $receivedDocumentQuery = ReceivedDocument::where('user_id', $owner->id);
        $stored = $receivedDocumentQuery->sole();
        $this->assertSame('other_expense', $stored->type->value);
        $this->assertNull($stored->number);
        $this->assertSame(
            '2026-03-10',
            $stored->expense_date?->format('Y-m-d'),
        );
        $this->assertSame('50.00', $stored->total);
    }

    #[Test]
    public function the_required_fields_follow_the_type(): void
    {
        $owner = $this->frontendUser();
        $component = $this->form(
            $owner,
            $this->businessOf($owner),
        );
        $component->set('details.type', 'received_invoice');
        $component->set('details.supplierVatPayer', true);

        $component->call('save');

        $component->assertHasErrors(
            [
                'details.number',
                'details.issueDate',
                'details.receivedDate',
                'details.vatLines.0.base',
                'details.lines.0.description',
                'details.lines.0.category_id',
                'counterparty.name',
            ],
        );
        $component->assertHasNoErrors(['details.expenseDate', 'details.total']);

        $component->set('details.type', 'other_expense');
        $component->call('save');

        $component->assertHasErrors(['details.expenseDate', 'details.total']);
        $component->assertHasNoErrors(
            [
                'details.number',
                'details.issueDate',
                'details.receivedDate',
            ],
        );
        $this->assertDatabaseMissing('received_documents', ['user_id' => $owner->id]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformedAmounts(): iterable
    {
        yield 'leading dot' => ['.50'];
        yield 'plus sign' => ['+50'];
        yield 'exponent' => ['1e2'];
        yield 'three decimals' => ['1.234'];
        yield 'negative' => ['-5'];
    }

    #[Test]
    #[DataProvider('malformedAmounts')]
    public function a_malformed_amount_is_a_field_error(string $amount): void
    {
        $owner = $this->frontendUser();
        $component = $this->otherExpenseForm($owner);

        $component->set('details.total', $amount);
        $component->call('save');

        $component->assertHasErrors(['details.total', 'details.lines.0.amount']);
        $this->assertDatabaseMissing('received_documents', ['user_id' => $owner->id]);
    }

    #[Test]
    public function an_amount_above_the_column_is_a_field_error(): void
    {
        $owner = $this->frontendUser();
        $component = $this->otherExpenseForm($owner);

        $component->set('details.total', '99999999999999999999.99');
        $component->call('save');

        $component->assertHasErrors(['details.total', 'details.lines.0.amount']);
        $this->assertDatabaseMissing('received_documents', ['user_id' => $owner->id]);
    }

    #[Test]
    public function a_value_of_another_type_than_the_input_gives_is_a_field_error(): void
    {
        $owner = $this->frontendUser();
        $component = $this->otherExpenseForm($owner);

        $component->set('details.lines.0.small_asset', '1');
        $component->set('details.lines.0.amount', 25);
        $component->call('save');

        $component->assertHasErrors(['details.lines.0.small_asset', 'details.lines.0.amount']);
        $this->assertDatabaseMissing('received_documents', ['user_id' => $owner->id]);
    }

    #[Test]
    public function the_last_remaining_line_takes_the_whole_document(): void
    {
        $owner = $this->frontendUser();
        $component = $this->otherExpenseForm($owner);
        $component->call('addLine');
        $component->set('details.lines.0.amount', '15.00');

        $component->call('removeLine', 1);

        $component->assertSet('details.lines.0.amount', '25.00');
    }

    #[Test]
    public function the_flags_are_prefilled_from_the_business_and_the_contact(): void
    {
        $owner = $this->frontendUser();
        $businessFactory = Business::factory();
        $nonPayer = $businessFactory->create(
            [
                'user_id' => $owner->id,
                'is_vat_payer' => false,
            ],
        );
        $contact = $this->contactOf($owner);
        $contact->update(['is_vat_payer' => true]);
        $component = $this->form(
            $owner,
            $this->businessOf($owner),
        );
        $component->set('details.type', 'received_invoice');
        $component->assertSet('details.customerVatPayer', true);

        $component->set('businessId', $nonPayer->id);
        $component->call('selectContact', $contact->id);

        $component->assertSet('details.customerVatPayer', false);
        $component->assertSet('details.supplierVatPayer', true);
        $component->assertSet('contactId', $contact->id);
        $component->assertSet('counterparty.name', $contact->name);
    }

    #[Test]
    public function a_second_document_with_the_same_supplier_and_number_is_an_error_of_the_number(): void
    {
        $owner = $this->frontendUser();
        $business = $this->businessOf($owner);
        foreach ([1, 2] as $attempt) {
            $component = $this->receiptWithoutVatForm($owner, $business);
            $component->set('counterparty.companyNumber', '27082440');
            $component->call('save');
        }

        $component->assertHasErrors(['details.number']);
        $this->assertDatabaseCount('received_documents', 1);
    }

    #[Test]
    public function a_changed_company_number_of_the_stored_contact_is_an_error_of_the_company_number(): void
    {
        $owner = $this->frontendUser();
        $contact = $this->contactOf($owner);
        $document = $this->createReceivedDocument(
            $owner,
            $this->receivedDocumentData(
                $this->businessOf($owner),
                $this->otherExpense($owner),
                ContactId::fromInt($contact->id),
            ),
        );
        $component = $this->form(
            $owner,
            null,
            $document->id->value,
        );
        $component->call('editParty', 'counterparty');
        $component->assertSee(
            __('parties.hints.document_contact_correction'),
        );
        $otherNumber = $contact->company_number === '27082440' ? '27074358' : '27082440';

        $component->set('counterparty.companyNumber', $otherNumber);
        $component->call('applyParty');
        $component->call('save');

        $component->assertHasErrors(['counterparty.companyNumber']);
        $component->assertSet('editingParty', 'counterparty');
        $this->assertDatabaseHas(
            'received_documents',
            [
                'id' => $document->id->value,
                'supplier_company_number' => $contact->company_number,
            ],
        );
    }

    #[Test]
    public function a_one_off_supplier_is_saved_to_the_contacts_on_request(): void
    {
        $owner = $this->frontendUser();
        $component = $this->receiptWithoutVatForm(
            $owner,
            $this->businessOf($owner),
        );
        $component->set('saveToContacts', true);

        $component->call('save');

        $component->assertHasNoErrors();
        $contactQuery = Contact::where('user_id', $owner->id);
        $contact = $contactQuery->sole();
        $this->assertDatabaseHas(
            'received_documents',
            [
                'user_id' => $owner->id,
                'contact_id' => $contact->id,
            ],
        );
    }

    #[Test]
    public function saving_the_supplier_beyond_the_contact_limit_shows_the_limit(): void
    {
        $owner = $this->frontendUser();
        $this->limitFrontendUser(LimitedEntity::CONTACT, 0);
        $component = $this->receiptWithoutVatForm(
            $owner,
            $this->businessOf($owner),
        );
        $component->set('saveToContacts', true);

        $component->call('save');

        $component->assertSet(
            'limitMessage',
            __('contacts.messages.limit_exceeded', ['limit' => 0]),
        );
        $this->assertDatabaseMissing('received_documents', ['user_id' => $owner->id]);
    }

    #[Test]
    public function a_receipt_above_the_limit_is_an_error_of_its_total(): void
    {
        $owner = $this->frontendUser();
        $component = $this->receiptWithoutVatForm(
            $owner,
            $this->businessOf($owner),
        );
        $component->set('details.total', '10000.01');

        $component->call('save');

        $component->assertHasErrors(['details.total']);
    }

    #[Test]
    public function lines_that_do_not_add_up_to_the_total_are_an_error_of_the_lines(): void
    {
        $owner = $this->frontendUser();
        $component = $this->otherExpenseForm($owner);
        $component->call('addLine');
        $this->fillLine(
            $component,
            $owner,
            1,
        );
        $component->set('details.lines.1.amount', '10.00');

        $component->call('save');

        $component->assertHasErrors(['details.lines']);
    }

    #[Test]
    public function editing_changes_the_type_of_a_stored_document(): void
    {
        $owner = $this->frontendUser();
        $document = $this->storedDocument($owner);
        $component = $this->form(
            $owner,
            null,
            $document->id->value,
        );
        $component->assertSet('details.type', 'other_expense');
        $component->assertSet('details.total', '123.45');

        $component->set('details.type', 'receipt');
        $component->set('details.number', 'UC-EDIT');
        $component->set('details.issueDate', '2026-01-15');
        $component->call('save');

        $component->assertHasNoErrors();
        $component->assertRedirect(
            route('frontend.received-documents.show', ['document' => $document->id->value]),
        );
        $this->assertDatabaseHas(
            'received_documents',
            [
                'id' => $document->id->value,
                'type' => 'receipt',
                'number' => 'UC-EDIT',
                'expense_date' => null,
            ],
        );
    }

    #[Test]
    public function a_document_stored_without_vat_offers_a_vat_row_when_vat_is_switched_on(): void
    {
        $owner = $this->frontendUser();
        $document = $this->storedDocument($owner);
        $component = $this->form(
            $owner,
            null,
            $document->id->value,
        );

        $component->set('details.type', 'received_invoice');
        $component->set('details.customerVatPayer', true);
        $component->set('details.supplierVatPayer', true);

        $component->assertSet('details.vatLines.0.rate', '21');
        $component->assertSet('details.lines.0.rate', '21');
    }

    #[Test]
    public function a_document_keeps_a_rate_the_reference_data_no_longer_has(): void
    {
        $owner = $this->frontendUser();
        $document = $this->createReceivedDocument(
            $owner,
            $this->receivedDocumentData(
                $this->businessOf($owner),
                $this->receivedInvoice($owner, '15'),
            ),
        );
        $component = $this->form(
            $owner,
            null,
            $document->id->value,
        );

        $component->set('details.note', 'Changed');
        $component->call('save');

        $component->assertHasNoErrors();
        $this->assertDatabaseHas(
            'received_document_lines',
            [
                'document_id' => $document->id->value,
                'rate' => '15.00',
            ],
        );
    }

    #[Test]
    public function a_line_keeps_its_archived_category_when_the_document_is_edited(): void
    {
        $owner = $this->frontendUser();
        $document = $this->storedDocument($owner);
        [$line] = $document->lines();
        $category = ReceivedDocumentCategory::findOrFail($line->categoryId->value);
        $category->update(['archived_at' => new DateTimeImmutable]);
        $component = $this->form(
            $owner,
            null,
            $document->id->value,
        );
        $archivedLabel = $category->name . ' (' . __('parties.statuses.archived') . ')';
        $component->call('addLine');
        // Offered on the line that has it, not on the new one
        $this->assertSame(
            1,
            substr_count(
                $component->html(),
                e($archivedLabel),
            ),
        );
        $component->call('removeLine', 1);

        $component->set('details.note', 'Changed');
        $component->call('save');

        $component->assertHasNoErrors();
        $this->assertDatabaseHas(
            'received_document_lines',
            [
                'document_id' => $document->id->value,
                'category_id' => $category->id,
            ],
        );
    }

    #[Test]
    public function a_removed_attachment_is_deleted_and_a_new_one_stored(): void
    {
        $owner = $this->frontendUser();
        $document = $this->createReceivedDocument(
            $owner,
            $this->receivedDocumentData(
                $this->businessOf($owner),
                $this->otherExpense($owner),
                uploads: [$this->incomingFile(
                    'receipt.pdf',
                    'application/pdf',
                    '%PDF-1.4 receipt',
                )],
            ),
        );
        [$removed] = $document->attachments;
        $component = $this->form(
            $owner,
            null,
            $document->id->value,
        );
        $fileFactory = UploadedFile::fake();

        $component->call('removeAttachment', $removed);
        $component->set(
            'newUploads',
            [$fileFactory->create(
                'new.pdf',
                100,
                'application/pdf',
            )],
        );
        $component->call('save');

        $component->assertHasNoErrors();
        $disk = Storage::disk('documents');
        $disk->assertMissing($removed);
        $stored = ReceivedDocument::findOrFail($document->id->value);
        $this->assertCount(1, $stored->attachments);
        $disk->assertExists($stored->attachments[0]);
    }

    #[Test]
    public function the_files_of_two_choices_are_all_attached(): void
    {
        $owner = $this->frontendUser();
        $component = $this->otherExpenseForm($owner);
        $fileFactory = UploadedFile::fake();

        foreach (['first.pdf', 'second.pdf'] as $name) {
            $component->set(
                'newUploads',
                [$fileFactory->create(
                    $name,
                    100,
                    'application/pdf',
                )],
            );
        }
        $component->call('save');

        $component->assertHasNoErrors();
        $receivedDocumentQuery = ReceivedDocument::where('user_id', $owner->id);
        $stored = $receivedDocumentQuery->sole();
        $this->assertCount(2, $stored->attachments);
    }

    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function refusedUploads(): iterable
    {
        yield 'above 10 MB' => [
            'large.pdf',
            10241,
            'application/pdf',
        ];
        yield 'not a pdf or image' => [
            'notes.txt',
            1,
            'text/plain',
        ];
    }

    #[Test]
    #[DataProvider('refusedUploads')]
    public function an_attachment_outside_the_limits_is_refused(
        string $name,
        int $kilobytes,
        string $mime,
    ): void {
        $owner = $this->frontendUser();
        $component = $this->otherExpenseForm($owner);
        $fileFactory = UploadedFile::fake();

        $component->set(
            'newUploads',
            [$fileFactory->create(
                $name,
                $kilobytes,
                $mime,
            )],
        );
        $component->call('save');

        $component->assertHasErrors(['uploads.0']);
        $this->assertDatabaseMissing('received_documents', ['user_id' => $owner->id]);
    }

    private function form(
        User $owner,
        ?Business $business,
        ?int $documentId = null,
    ): Testable {
        $this->actingAs($owner);
        $component = Livewire::test(
            ReceivedDocumentForm::class,
            ['documentId' => $documentId],
        );
        if ($business !== null) {
            $component->set('businessId', $business->id);
        }

        return $component;
    }

    /** A complete other expense of 25.00 CZK with one line. */
    private function otherExpenseForm(User $owner): Testable
    {
        $component = $this->form(
            $owner,
            $this->businessOf($owner),
        );
        $component->set('details.type', 'other_expense');
        $component->set('details.expenseDate', '2026-03-10');
        $component->set('details.total', '25.00');
        $this->fillSupplier($component);
        $this->fillLine($component, $owner);

        return $component;
    }

    /** A complete receipt of 80.00 CZK from a supplier who is no VAT payer. */
    private function receiptWithoutVatForm(User $owner, Business $business): Testable
    {
        $component = $this->form($owner, $business);
        $component->set('details.type', 'receipt');
        $this->fillTaxDocument($component, 'UC-80');
        $component->set('details.total', '80.00');
        $this->fillLine($component, $owner);

        return $component;
    }

    private function fillTaxDocument(Testable $component, string $number): void
    {
        $component->set('details.number', $number);
        $component->set('details.issueDate', '2026-03-02');
        $this->fillSupplier($component);
    }

    private function fillSupplier(Testable $component): void
    {
        $component->set('counterparty.name', 'Dodavatel s.r.o.');
        $component->set('counterparty.street', 'Hlavní 1');
        $component->set('counterparty.city', 'Brno');
        $component->set('counterparty.postalCode', '602 00');
    }

    private function fillLine(
        Testable $component,
        User $owner,
        int $index = 0,
    ): void {
        $category = $this->categoryOf($owner);
        $component->set('details.lines.' . $index . '.description', 'Office supplies');
        $component->set('details.lines.' . $index . '.category_id', (string) $category->value);
    }

    /** An other expense of 123.45 CZK from a one-off supplier. */
    private function storedDocument(User $owner): ReceivedDocumentDTO
    {
        return $this->createReceivedDocument(
            $owner,
            $this->receivedDocumentData(
                $this->businessOf($owner),
                $this->otherExpense($owner),
            ),
        );
    }

    private function contactOf(User $owner): Contact
    {
        $contactFactory = Contact::factory();
        $contact = $contactFactory->create(['user_id' => $owner->id]);
        $addressFactory = Address::factory();
        $addressFactory->create(['business_id' => null, 'contact_id' => $contact->id]);

        return $contact;
    }
}
