<?php

namespace Tests\Feature\Models;

use App\Models\IssuedDocument;
use App\Models\IssuedDocumentLine;
use App\Models\Product;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class IssuedDocumentLineFeatureTest extends TestCase
{
    #[Test]
    public function can_create_a_line(): void
    {
        $invoiceFactory = IssuedDocument::factory();
        $invoice = $invoiceFactory->create();
        $productFactory = Product::factory();
        $product = $productFactory->create();

        $invoiceProductFactory = IssuedDocumentLine::factory();
        $invoiceProduct = $invoiceProductFactory->create(
            [
                'document_id' => $invoice->id,
                'product_id' => $product->id,
                'name' => 'Test Product',
                'quantity' => 2,
                'price' => 100.00,
                'tax_rate' => 21.00,
            ],
        );

        $this->assertDatabaseHas(
            'issued_document_lines',
            [
                'id' => $invoiceProduct->id,
                'document_id' => $invoice->id,
                'product_id' => $product->id,
                'name' => 'Test Product',
                'quantity' => 2,
                'price' => 100.00,
                'tax_rate' => 21.00,
            ],
        );
    }

    #[Test]
    public function document_relationship_works_correctly(): void
    {
        $invoiceFactory = IssuedDocument::factory();
        $invoice = $invoiceFactory->create();
        $invoiceProductFactory = IssuedDocumentLine::factory();
        $invoiceProduct = $invoiceProductFactory->create(['document_id' => $invoice->id]);

        $relationship = $invoiceProduct->document();
        $this->assertInstanceOf(BelongsTo::class, $relationship);
        $this->assertEquals($invoice->id, $invoiceProduct->document->id);
    }

    #[Test]
    public function product_relationship_works_correctly(): void
    {
        $productFactory = Product::factory();
        $product = $productFactory->create();
        $invoiceProductFactory = IssuedDocumentLine::factory();
        $invoiceProduct = $invoiceProductFactory->create(['product_id' => $product->id]);

        $relationship = $invoiceProduct->product();
        $this->assertInstanceOf(BelongsTo::class, $relationship);
        $this->assertEquals($product->id, $invoiceProduct->product->id);
    }

    #[Test]
    public function can_create_custom_product_without_product_relation(): void
    {
        $invoiceFactory = IssuedDocument::factory();
        $invoice = $invoiceFactory->create();

        $invoiceProductFactory = IssuedDocumentLine::factory();
        $invoiceProduct = $invoiceProductFactory->create(
            [
                'document_id' => $invoice->id,
                'product_id' => null,
                'name' => 'Custom Product',
                'is_custom_product' => true,
                'price' => 150.00,
                'quantity' => 1,
                'tax_rate' => 0.00,
            ],
        );

        $this->assertTrue($invoiceProduct->is_custom_product);
        $this->assertNull($invoiceProduct->product_id);
        $this->assertNull($invoiceProduct->product);
        $this->assertEquals('Custom Product', $invoiceProduct->name);
    }

    #[Test]
    public function stores_a_fractional_quantity(): void
    {
        $invoiceProductFactory = IssuedDocumentLine::factory();
        $invoiceProduct = $invoiceProductFactory->create(['quantity' => '1.5']);

        $this->assertSame('1.500', $invoiceProduct->fresh()->quantity);
    }
}
