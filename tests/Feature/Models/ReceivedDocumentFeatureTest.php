<?php

declare(strict_types=1);

namespace Tests\Feature\Models;

use App\Domain\Payment\Enums\PaymentMethodCode;
use App\Models\BankAccount;
use App\Models\Contact;
use App\Models\PaymentMethod;
use App\Models\ReceivedDocument;
use App\Models\ReceivedDocumentCategory;
use App\Models\Status;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\WithFaker;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Feature tests for ReceivedDocument Model
 *
 * Tests database relationships, business logic, and model behavior requiring database interactions
 * Tests received document persistence and related records
 */
final class ReceivedDocumentFeatureTest extends TestCase
{
    use WithFaker;

    #[Test]
    public function can_create_received_document_with_factory(): void
    {
        $receivedDocumentFactory = ReceivedDocument::factory();
        $receivedDocument = $receivedDocumentFactory->create();

        $this->assertDatabaseHas(
            'received_documents',
            [
                'id' => $receivedDocument->id,
                'amount' => $receivedDocument->amount,
                'description' => $receivedDocument->description,
            ],
        );
    }

    #[Test]
    public function stores_the_document_snapshot_with_the_received_document(): void
    {
        $receivedDocumentFactory = ReceivedDocument::factory();
        $receivedDocument = $receivedDocumentFactory->create(
            [
                'supplier_name' => 'Document supplier',
                'customer_name' => 'Document customer',
                'attachments' => ['receipts/receipt.pdf'],
            ],
        );
        $receivedDocument = $receivedDocument->fresh();

        $this->assertSame('Document supplier', $receivedDocument->supplier_name);
        $this->assertSame('Document customer', $receivedDocument->customer_name);
        $this->assertSame(['receipts/receipt.pdf'], $receivedDocument->attachments);
    }

    #[Test]
    public function casts_work_correctly(): void
    {
        $receivedDocumentFactory = ReceivedDocument::factory();
        $receivedDocument = $receivedDocumentFactory->create(
            [
                'date' => '2025-06-18',
                'amount' => '123.45',
                'tax_amount' => '25.67',
                'tax_included' => 1,
                'attachments' => ['file1.pdf', 'file2.jpg'],
            ],
        );

        $this->assertInstanceOf(Carbon::class, $receivedDocument->date);
        $this->assertIsString($receivedDocument->amount); // Decimal cast returns string
        $this->assertEquals('123.45', $receivedDocument->amount);
        $this->assertIsString($receivedDocument->tax_amount);
        $this->assertEquals('25.67', $receivedDocument->tax_amount);
        $this->assertIsBool($receivedDocument->tax_included);
        $this->assertTrue($receivedDocument->tax_included);
        $this->assertIsArray($receivedDocument->attachments);
        $this->assertEquals(['file1.pdf', 'file2.jpg'], $receivedDocument->attachments);
    }

    #[Test]
    public function belongs_to_user_relationship(): void
    {
        $userFactory = User::factory();
        $user = $userFactory->create();
        $receivedDocumentFactory = ReceivedDocument::factory();
        $receivedDocument = $receivedDocumentFactory->create(['user_id' => $user->id]);

        $this->assertInstanceOf(User::class, $receivedDocument->user);
        $this->assertEquals($user->id, $receivedDocument->user->id);
        $this->assertEquals($user->name, $receivedDocument->user->name);
    }

    #[Test]
    public function the_received_document_links_its_business_contact_and_contact_account(): void
    {
        $userFactory = User::factory();
        $user = $userFactory->create();
        $contactFactory = Contact::factory();
        $contact = $contactFactory->create(['user_id' => $user->id]);
        $bankAccountFactory = BankAccount::factory();
        $bankAccountFactory = $bankAccountFactory->ownedBy($contact);
        $account = $bankAccountFactory->create();
        $receivedDocumentFactory = ReceivedDocument::factory();
        $receivedDocument = $receivedDocumentFactory->create(
            [
                'user_id' => $user->id,
                'contact_id' => $contact->id,
                'bank_account_id' => $account->id,
            ],
        );

        $this->assertSame($user->id, $receivedDocument->business->user_id);
        $this->assertSame($contact->id, $receivedDocument->contact->id);
        $this->assertSame($account->id, $receivedDocument->bankAccount->id);
    }

    #[Test]
    public function belongs_to_category_relationship(): void
    {
        $receivedDocumentCategoryFactory = ReceivedDocumentCategory::factory();
        $category = $receivedDocumentCategoryFactory->create();
        $receivedDocumentFactory = ReceivedDocument::factory();
        $receivedDocument = $receivedDocumentFactory->create(['category_id' => $category->id]);

        $this->assertInstanceOf(ReceivedDocumentCategory::class, $receivedDocument->category);
        $this->assertEquals($category->id, $receivedDocument->category->id);
    }

    #[Test]
    public function belongs_to_payment_method_relationship(): void
    {
        $paymentMethodQuery = PaymentMethod::where('slug', PaymentMethodCode::BANK_ACCOUNT->value);
        $paymentMethod = $paymentMethodQuery->firstOrFail();
        $receivedDocumentFactory = ReceivedDocument::factory();
        $receivedDocument = $receivedDocumentFactory->create(['payment_method_id' => $paymentMethod->id]);

        $this->assertInstanceOf(PaymentMethod::class, $receivedDocument->paymentMethod);
        $this->assertEquals($paymentMethod->id, $receivedDocument->paymentMethod->id);
    }

    #[Test]
    public function belongs_to_status_relationship(): void
    {
        $statusFactory = Status::factory();
        $status = $statusFactory->create();
        $receivedDocumentFactory = ReceivedDocument::factory();
        $receivedDocument = $receivedDocumentFactory->create(['status_id' => $status->id]);

        $this->assertInstanceOf(Status::class, $receivedDocument->status);
        $this->assertEquals($status->id, $receivedDocument->status->id);
    }

    #[Test]
    public function factory_states_work_correctly(): void
    {
        $receivedDocumentFactory = ReceivedDocument::factory();
        $amountFactory = $receivedDocumentFactory->amount(250.00);
        $amountReceivedDocument = $amountFactory->create();
        $taxIncludedFactory = $receivedDocumentFactory->taxIncluded();
        $taxIncludedReceivedDocument = $taxIncludedFactory->create();
        $noTaxFactory = $receivedDocumentFactory->noTax();
        $noTaxReceivedDocument = $noTaxFactory->create();

        $this->assertEquals('250.00', $amountReceivedDocument->amount);
        $this->assertTrue($taxIncludedReceivedDocument->tax_included);
        $this->assertEquals('0.00', $noTaxReceivedDocument->tax_amount);
        $this->assertFalse($noTaxReceivedDocument->tax_included);
    }

    #[Test]
    public function factory_for_user_state_works(): void
    {
        $userFactory = User::factory();
        $user = $userFactory->create();
        $receivedDocumentFactory = ReceivedDocument::factory();
        $ownedFactory = $receivedDocumentFactory->forUser($user);
        $receivedDocument = $ownedFactory->create();

        $this->assertEquals($user->id, $receivedDocument->user_id);
        $this->assertEquals($user->id, $receivedDocument->user->id);
    }

    #[Test]
    public function factory_from_date_state_works(): void
    {
        $date = new \DateTime('2025-01-15');
        $receivedDocumentFactory = ReceivedDocument::factory();
        $datedFactory = $receivedDocumentFactory->fromDate($date);
        $receivedDocument = $datedFactory->create();

        $this->assertEquals(
            '2025-01-15',
            $receivedDocument->date->format('Y-m-d'),
        );
    }

    #[Test]
    public function can_update_received_document(): void
    {
        $receivedDocumentFactory = ReceivedDocument::factory();
        $receivedDocument = $receivedDocumentFactory->create();

        $newData = [
            'amount' => 299.99,
            'description' => 'Updated received document description',
            'tax_included' => false,
        ];

        $receivedDocument->update($newData);

        $this->assertDatabaseHas(
            'received_documents',
            array_merge(
                ['id' => $receivedDocument->id],
                $newData,
            ),
        );
    }

    #[Test]
    public function can_delete_received_document(): void
    {
        $receivedDocumentFactory = ReceivedDocument::factory();
        $receivedDocument = $receivedDocumentFactory->create();
        $receivedDocumentId = $receivedDocument->id;

        $receivedDocument->delete();

        $this->assertDatabaseMissing('received_documents', ['id' => $receivedDocumentId]);
    }

    #[Test]
    public function can_store_a_received_document_without_a_contact_or_account(): void
    {
        $receivedDocumentFactory = ReceivedDocument::factory();
        $receivedDocument = $receivedDocumentFactory->create(['contact_id' => null, 'bank_account_id' => null]);

        $this->assertNull($receivedDocument->fresh()->contact);
        $this->assertNull($receivedDocument->fresh()->bankAccount);
    }

    #[Test]
    public function currency_field_can_store_different_currencies(): void
    {
        $receivedDocumentFactory = ReceivedDocument::factory();
        $usdReceivedDocument = $receivedDocumentFactory->create(['currency' => 'USD']);
        $eurReceivedDocument = $receivedDocumentFactory->create(['currency' => 'EUR']);
        $gbpReceivedDocument = $receivedDocumentFactory->create(['currency' => 'GBP']);

        $this->assertEquals('USD', $usdReceivedDocument->currency);
        $this->assertEquals('EUR', $eurReceivedDocument->currency);
        $this->assertEquals('GBP', $gbpReceivedDocument->currency);
    }

    #[Test]
    public function reference_number_can_be_null(): void
    {
        $receivedDocumentFactory = ReceivedDocument::factory();
        $receivedDocument = $receivedDocumentFactory->create(['reference_number' => null]);

        $this->assertNull($receivedDocument->reference_number);
    }

    #[Test]
    public function tax_calculations_work_correctly(): void
    {
        $receivedDocumentFactory = ReceivedDocument::factory();
        $receivedDocument = $receivedDocumentFactory->create(
            [
                'amount' => '100.00',
                'tax_amount' => '21.00',
                'tax_included' => true,
            ],
        );

        $this->assertEquals('100.00', $receivedDocument->amount);
        $this->assertEquals('21.00', $receivedDocument->tax_amount);
        $this->assertTrue($receivedDocument->tax_included);
    }
}
