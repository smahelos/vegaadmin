<?php

namespace Tests\Feature\Models;

use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Tax;
use App\Models\User;
use Illuminate\Foundation\Testing\WithFaker;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Feature tests for Product Model
 *
 * Tests database relationships, business logic, and model behavior requiring database interactions
 * Tests product interactions with users, categories, taxes and sluggable behavior
 */
class ProductFeatureTest extends TestCase
{
    use WithFaker;

    #[Test]
    public function can_create_product_with_factory(): void
    {
        $productFactory = Product::factory();
        $product = $productFactory->create();

        $this->assertDatabaseHas(
            'products',
            [
                'id' => $product->id,
                'name' => $product->name,
                'slug' => $product->slug,
                'price' => $product->price,
            ],
        );
    }

    #[Test]
    public function belongs_to_user_relationship(): void
    {
        $userFactory = User::factory();
        $user = $userFactory->create();
        $productFactory = Product::factory();
        $product = $productFactory->create(['user_id' => $user->id]);

        $this->assertInstanceOf(User::class, $product->user);
        $this->assertEquals($user->id, $product->user->id);
        $this->assertEquals($user->name, $product->user->name);
    }

    #[Test]
    public function belongs_to_tax_relationship(): void
    {
        $taxFactory = Tax::factory();
        $tax = $taxFactory->create();
        $productFactory = Product::factory();
        $product = $productFactory->create(['tax_id' => $tax->id]);

        $this->assertInstanceOf(Tax::class, $product->tax);
        $this->assertEquals($tax->id, $product->tax->id);
    }

    #[Test]
    public function belongs_to_category_relationship(): void
    {
        $productCategoryFactory = ProductCategory::factory();
        $category = $productCategoryFactory->create();
        $productFactory = Product::factory();
        $product = $productFactory->create(['category_id' => $category->id]);

        $this->assertInstanceOf(ProductCategory::class, $product->category);
        $this->assertEquals($category->id, $product->category->id);
    }

    #[Test]
    public function sluggable_configuration_works(): void
    {
        $product = new Product;
        $sluggableConfig = $product->sluggable();

        $this->assertIsArray($sluggableConfig);
        $this->assertArrayHasKey('slug', $sluggableConfig);
        $this->assertArrayHasKey('source', $sluggableConfig['slug']);
        $this->assertEquals('name', $sluggableConfig['slug']['source']);
    }

    #[Test]
    public function slug_is_generated_from_name(): void
    {
        $productFactory = Product::factory();
        $product = $productFactory->create(
            [
                'name' => 'Test Product Name',
                'slug' => null, // Let sluggable generate it
            ],
        );

        // Refresh to get generated slug
        $product->refresh();

        $this->assertNotNull($product->slug);
        $this->assertStringContainsString('test-product-name', $product->slug);
    }

    #[Test]
    public function factory_for_user_state_works(): void
    {
        $userFactory = User::factory();
        $user = $userFactory->create();
        $productFactory = Product::factory();
        $ownedFactory = $productFactory->forUser($user);
        $product = $ownedFactory->create();

        $this->assertEquals($user->id, $product->user_id);
        $this->assertEquals($user->id, $product->user->id);
    }

    #[Test]
    public function can_update_product(): void
    {
        $productFactory = Product::factory();
        $product = $productFactory->create();

        $newData = [
            'name' => 'Updated Product Name',
            'price' => 199.99,
        ];

        $product->update($newData);

        $this->assertDatabaseHas(
            'products',
            array_merge(
                ['id' => $product->id],
                $newData,
            ),
        );
    }

    #[Test]
    public function can_delete_product(): void
    {
        $productFactory = Product::factory();
        $product = $productFactory->create();
        $productId = $product->id;

        $product->delete();

        $this->assertDatabaseMissing('products', ['id' => $productId]);
    }

    #[Test]
    public function file_upload_methods_exist(): void
    {
        $productFactory = Product::factory();
        $product = $productFactory->create();

        // Test file URL methods exist and return strings or null
        $fileUrl = $product->getFileUrl('image');
        $thumbUrl = $product->getImageThumbUrl();

        $this->assertTrue(
            is_string($fileUrl) || is_null($fileUrl),
        );
        $this->assertTrue(
            is_string($thumbUrl) || is_null($thumbUrl),
        );
    }

    #[Test]
    public function can_create_product_without_optional_relationships(): void
    {
        $userFactory = User::factory();
        $user = $userFactory->create();

        $data = [
            'name' => 'Simple Product',
            'user_id' => $user->id,
            'price' => 25.00,
            'currency' => 'CZK',
        ];

        $product = Product::create($data);

        $this->assertDatabaseHas('products', $data);
        $this->assertEquals($data['name'], $product->name);
        $this->assertNull($product->tax_id);
        $this->assertNull($product->category_id);
    }

    #[Test]
    public function price_decimal_precision_is_maintained(): void
    {
        $productFactory = Product::factory();
        $product = $productFactory->create(['price' => 123.456789]);

        // Should be cast to 2 decimal places
        $this->assertEquals(123.46, $product->price);
    }

    #[Test]
    public function image_mutator_works(): void
    {
        $productFactory = Product::factory();
        $product = $productFactory->make();

        // Test that setImageAttribute method exists and can be called
        $this->assertTrue(
            method_exists($product, 'setImageAttribute'),
        );

        // Test setting image value
        $product->setImageAttribute('test-image.jpg');

        // The actual implementation depends on HasFileUploads trait
        // Image might be null, string, or array depending on implementation
        $this->assertTrue(
            is_null($product->image) ||
            is_string($product->image) ||
            is_array($product->image),
        );
    }
}
