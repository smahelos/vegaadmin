<?php

declare(strict_types=1);

namespace Tests\Feature\Database\Migrations;

use App\Models\BankAccount;
use App\Models\Business;
use App\Models\Contact;
use App\Models\IssuedDocument;
use App\Models\IssuedDocumentLine;
use App\Models\Product;
use App\Models\ReceivedDocument;
use App\Models\ReceivedDocumentCategory;
use App\Models\ReceivedDocumentLine;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPlan;
use App\Models\SubscriptionPlanFeature;
use App\Models\Tax;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AssertsDatabaseRefusal;
use Tests\TestCase;

/**
 * A document never disappears or changes because something else is deleted: the foreign keys
 * of invoices, their lines, received documents and Billex's own payments restrict, and only the parts a
 * record owns are deleted with it.
 */
final class ReferentialIntegrityTest extends TestCase
{
    use AssertsDatabaseRefusal;

    #[Test]
    public function an_invoice_keeps_its_business_contact_account_payment_method_status_and_owner(): void
    {
        $invoiceFactory = IssuedDocument::factory();
        $invoice = $invoiceFactory->create();
        $business = Business::findOrFail($invoice->business_id);
        $bankAccountFactory = BankAccount::factory();
        $bankAccountFactory = $bankAccountFactory->ownedBy($business);
        $account = $bankAccountFactory->create();
        $contactFactory = Contact::factory();
        $contact = $contactFactory->create(['user_id' => $invoice->user_id]);
        $invoice->forceFill(
            ['contact_id' => $contact->id, 'bank_account_id' => $account->id],
        );
        $invoice->save();

        $this->assertDeleteRefused($business);
        $this->assertDeleteRefused($contact);
        $this->assertDeleteRefused($account);
        $this->assertDeleteRefused($invoice->paymentMethod);
        $this->assertForceDeleteRefused(
            User::findOrFail($invoice->user_id),
        );

        $this->assertDatabaseHas(
            'issued_documents',
            [
                'id' => $invoice->id,
                'business_id' => $business->id,
                'contact_id' => $contact->id,
                'bank_account_id' => $account->id,
                'payment_method_id' => $invoice->payment_method_id,
                'user_id' => $invoice->user_id,
            ],
        );
    }

    #[Test]
    public function an_invoice_line_keeps_its_product(): void
    {
        $invoiceProductFactory = IssuedDocumentLine::factory();
        $line = $invoiceProductFactory->create();

        $this->assertDeleteRefused(
            Product::findOrFail($line->product_id),
        );
        $this->assertDatabaseHas('issued_document_lines', ['id' => $line->id, 'product_id' => $line->product_id]);
    }

    #[Test]
    public function the_same_product_can_be_on_several_lines_of_one_invoice(): void
    {
        $invoiceProductFactory = IssuedDocumentLine::factory();
        $line = $invoiceProductFactory->create();

        $invoiceProductFactory->create(
            [
                'document_id' => $line->document_id,
                'product_id' => $line->product_id,
            ],
        );

        $invoiceProductQuery = IssuedDocumentLine::where('document_id', $line->document_id);
        $this->assertSame(
            2,
            $invoiceProductQuery->count(),
        );
    }

    #[Test]
    public function deleting_an_invoice_deletes_its_lines(): void
    {
        $invoiceProductFactory = IssuedDocumentLine::factory();
        $line = $invoiceProductFactory->create();

        $invoice = IssuedDocument::findOrFail($line->document_id);
        $invoice->delete();

        $this->assertDatabaseMissing('issued_document_lines', ['id' => $line->id]);
    }

    #[Test]
    public function a_product_keeps_its_tax_rate_and_category(): void
    {
        $productFactory = Product::factory();
        $product = $productFactory->create();

        $this->assertDeleteRefused(
            Tax::findOrFail($product->tax_id),
        );
        $this->assertDeleteRefused($product->category);
    }

    #[Test]
    public function a_received_document_keeps_its_business_contact_account_and_line_categories(): void
    {
        $receivedDocumentFactory = ReceivedDocument::factory();
        $receivedDocument = $receivedDocumentFactory->create();
        $contactFactory = Contact::factory();
        $contact = $contactFactory->create(['user_id' => $receivedDocument->user_id]);
        $bankAccountFactory = BankAccount::factory();
        $bankAccountFactory = $bankAccountFactory->ownedBy($contact);
        $account = $bankAccountFactory->create();
        $receivedDocument->forceFill(
            ['contact_id' => $contact->id, 'bank_account_id' => $account->id],
        );
        $receivedDocument->save();
        $categoryFactory = ReceivedDocumentCategory::factory();
        $category = $categoryFactory->create(['user_id' => $receivedDocument->user_id]);
        $line = ReceivedDocumentLine::create(
            [
                'document_id' => $receivedDocument->id,
                'description' => 'Office supplies',
                'category_id' => $category->id,
                'amount' => $receivedDocument->total,
            ],
        );

        $this->assertDeleteRefused(
            Business::findOrFail($receivedDocument->business_id),
        );
        $this->assertDeleteRefused($contact);
        $this->assertDeleteRefused($account);
        $this->assertDeleteRefused($category);

        $receivedDocument->delete();
        $this->assertDatabaseMissing('received_documents', ['id' => $receivedDocument->id]);
        $this->assertModelMissing($line);
    }

    #[Test]
    public function billex_payments_keep_their_subscription_plan_and_user(): void
    {
        $paymentFactory = SubscriptionPayment::factory();
        $payment = $paymentFactory->create();
        $subscription = $payment->subscription;

        $this->assertDeleteRefused($subscription);
        $this->assertDeleteRefused(
            SubscriptionPlan::findOrFail($subscription->subscription_plan_id),
        );
        $this->assertForceDeleteRefused(
            User::findOrFail($subscription->user_id),
        );
    }

    #[Test]
    public function deleting_a_plan_feature_removes_it_from_plans(): void
    {
        $subscriptionPlanFactory = SubscriptionPlan::factory();
        $plan = $subscriptionPlanFactory->create();
        $subscriptionPlanFeatureFactory = SubscriptionPlanFeature::factory();
        $feature = $subscriptionPlanFeatureFactory->create();
        $subscriptionPlanSubscriptionPlanFeatureQuery = DB::table('subscription_plan_subscription_plan_feature');
        $subscriptionPlanSubscriptionPlanFeatureQuery->insert(
            [
                'subscription_plan_id' => $plan->id,
                'subscription_plan_feature_id' => $feature->id,
            ],
        );

        $feature->forceDelete();

        $this->assertDatabaseMissing('subscription_plan_subscription_plan_feature', ['subscription_plan_id' => $plan->id]);
    }

    #[Test]
    public function product_slugs_are_unique_per_user(): void
    {
        $productFactory = Product::factory();
        $product = $productFactory->create();
        $userFactory = User::factory();
        $otherUser = $userFactory->create();

        $productFactory->create(['user_id' => $otherUser->id, 'slug' => $product->slug]);

        $this->assertRefused(
            fn () => $productFactory->create(['user_id' => $product->user_id, 'slug' => $product->slug]),
            1062,
        );
    }

    private function assertDeleteRefused(Model $model): void
    {
        $this->assertRefused(fn () => $model->delete(), 1451);
    }

    private function assertForceDeleteRefused(User $user): void
    {
        $this->assertRefused(fn () => $user->forceDelete(), 1451);
    }
}
