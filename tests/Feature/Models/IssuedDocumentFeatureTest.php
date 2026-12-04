<?php

namespace Tests\Feature\Models;

use App\Domain\Payment\Enums\PaymentMethodCode;
use App\Models\IssuedDocument;
use App\Models\PaymentMethod;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class IssuedDocumentFeatureTest extends TestCase
{
    #[Test]
    public function it_can_be_created_with_factory(): void
    {
        $invoiceFactory = IssuedDocument::factory();
        $invoice = $invoiceFactory->create();

        $this->assertInstanceOf(IssuedDocument::class, $invoice);
        $this->assertDatabaseHas('issued_documents', [
            'id' => $invoice->id,
        ]);
    }

    #[Test]
    public function it_belongs_to_user(): void
    {
        $userFactory = User::factory();
        $user = $userFactory->create();
        $invoiceFactory = IssuedDocument::factory();
        $invoice = $invoiceFactory->create(['user_id' => $user->id]);

        $relation = $invoice->user();
        $this->assertInstanceOf(BelongsTo::class, $relation);
        $this->assertEquals($user->id, $invoice->user->id);
    }

    #[Test]
    public function it_belongs_to_payment_method(): void
    {
        $paymentMethodQuery = PaymentMethod::where('slug', PaymentMethodCode::BANK_ACCOUNT->value);
        $paymentMethod = $paymentMethodQuery->firstOrFail();
        $invoiceFactory = IssuedDocument::factory();
        $invoice = $invoiceFactory->create(['payment_method_id' => $paymentMethod->id]);

        $relation = $invoice->paymentMethod();
        $this->assertInstanceOf(BelongsTo::class, $relation);
        $this->assertEquals($paymentMethod->id, $invoice->paymentMethod->id);
    }

    #[Test]
    public function total_is_stored_and_read_back_without_a_float(): void
    {
        // A float holds this amount as 9007199254740992
        $invoiceFactory = IssuedDocument::factory();
        $invoice = $invoiceFactory->create(
            [
                'total' => '9007199254740993.01',
                'currency' => 'CZK',
            ],
        );

        $invoice->refresh();
        $this->assertSame('9007199254740993.01', $invoice->total);
    }
}
