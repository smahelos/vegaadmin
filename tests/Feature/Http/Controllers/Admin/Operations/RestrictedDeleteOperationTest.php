<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Admin\Operations;

use App\Models\IssuedDocument;
use App\Models\Product;
use App\Models\ReceivedDocument;
use App\Models\Status;
use App\Models\Subscription;
use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Traits\CreatesAdminTestEnvironment;

final class RestrictedDeleteOperationTest extends TestCase
{
    use CreatesAdminTestEnvironment;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpAdminTestEnvironment();
        $this->actingAs($this->adminUser, 'backpack');
    }

    /**
     * Each admin CRUD with the operation, and a row that refers to one of its entries.
     *
     * @return array<string, array{string, string, Closure(): int}>
     */
    public static function referencedEntryProvider(): array
    {
        return [
            'received document category' => [
                'received-document-category',
                'received_document_categories',
                static function (): int {
                    $receivedDocumentFactory = ReceivedDocument::factory();
                    $receivedDocument = $receivedDocumentFactory->create();

                    return $receivedDocument->category_id;
                },
            ],
            'payment method' => [
                'payment-method',
                'payment_methods',
                static function (): int {
                    $invoiceFactory = IssuedDocument::factory();
                    $invoice = $invoiceFactory->create();

                    return $invoice->payment_method_id;
                },
            ],
            'product category' => [
                'product-category',
                'product_categories',
                static function (): int {
                    $productFactory = Product::factory();
                    $product = $productFactory->create();

                    return $product->category_id;
                },
            ],
            'status' => [
                'status',
                'statuses',
                static function (): int {
                    $statusFactory = Status::factory();
                    $status = $statusFactory->create();

                    $receivedDocumentFactory = ReceivedDocument::factory();
                    $receivedDocument = $receivedDocumentFactory->create(['status_id' => $status->id]);

                    return $receivedDocument->status_id;
                },
            ],
            'subscription plan' => [
                'subscription-plan',
                'subscription_plans',
                static function (): int {
                    $subscriptionFactory = Subscription::factory();
                    $subscription = $subscriptionFactory->create();

                    return $subscription->subscription_plan_id;
                },
            ],
            'tax' => [
                'tax',
                'taxes',
                static function (): int {
                    $productFactory = Product::factory();
                    $product = $productFactory->create();

                    return $product->tax_id;
                },
            ],
        ];
    }

    /**
     * @param  Closure(): int  $createReferencedEntry
     */
    #[Test]
    #[DataProvider('referencedEntryProvider')]
    public function destroy_of_a_referenced_entry_answers_with_a_notification(
        string $route,
        string $table,
        Closure $createReferencedEntry,
    ): void {
        $id = $createReferencedEntry();

        $response = $this->deleteJson('/admin/' . $route . '/' . $id);
        $response->assertOk();
        $response->assertExactJson(
            ['error' => [__('general.messages.delete_referenced')]],
        );

        $this->assertDatabaseHas($table, ['id' => $id]);
    }
}
