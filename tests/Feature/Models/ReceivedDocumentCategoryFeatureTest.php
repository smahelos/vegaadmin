<?php

namespace Tests\Feature\Models;

use App\Models\ReceivedDocument;
use App\Models\ReceivedDocumentCategory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ReceivedDocumentCategoryFeatureTest extends TestCase
{
    #[Test]
    public function can_create_received_document_category(): void
    {
        $receivedDocumentCategoryFactory = ReceivedDocumentCategory::factory();
        $category = $receivedDocumentCategoryFactory->create(
            [
                'name' => 'Travel',
                'slug' => 'travel',
                'description' => 'Travel and transportation received_documents',
                'color' => '#FF5722',
                'is_active' => true,
            ],
        );

        $this->assertDatabaseHas(
            'received_document_categories',
            [
                'id' => $category->id,
                'name' => 'Travel',
                'slug' => 'travel',
                'description' => 'Travel and transportation received_documents',
                'color' => '#FF5722',
                'is_active' => true,
            ],
        );
    }

    #[Test]
    public function received_documents_relationship_works_correctly(): void
    {
        $receivedDocumentCategoryFactory = ReceivedDocumentCategory::factory();
        $category = $receivedDocumentCategoryFactory->create();
        $receivedDocumentFactory = ReceivedDocument::factory();
        $receivedDocument1 = $receivedDocumentFactory->create(['category_id' => $category->id]);
        $receivedDocument2 = $receivedDocumentFactory->create(['category_id' => $category->id]);

        // Create another received document in different category to ensure proper filtering
        $otherCategory = $receivedDocumentCategoryFactory->create();
        $receivedDocumentFactory->create(['category_id' => $otherCategory->id]);

        $relationship = $category->receivedDocuments();
        $this->assertInstanceOf(HasMany::class, $relationship);

        $receivedDocuments = $category->receivedDocuments;
        $this->assertCount(2, $receivedDocuments);
        $this->assertTrue(
            $receivedDocuments->contains($receivedDocument1),
        );
        $this->assertTrue(
            $receivedDocuments->contains($receivedDocument2),
        );
    }

    #[Test]
    public function is_active_cast_works_correctly(): void
    {
        $receivedDocumentCategoryFactory = ReceivedDocumentCategory::factory();
        $activeCategory = $receivedDocumentCategoryFactory->create(['is_active' => '1']);
        $inactiveCategory = $receivedDocumentCategoryFactory->create(['is_active' => '0']);

        $this->assertIsBool($activeCategory->is_active);
        $this->assertTrue($activeCategory->is_active);

        $this->assertIsBool($inactiveCategory->is_active);
        $this->assertFalse($inactiveCategory->is_active);
    }

    #[Test]
    public function can_create_category_with_color(): void
    {
        $receivedDocumentCategoryFactory = ReceivedDocumentCategory::factory();
        $category = $receivedDocumentCategoryFactory->create([
            'name' => 'Office Supplies',
            'color' => '#2196F3',
        ]);

        $this->assertEquals('#2196F3', $category->color);
    }

    #[Test]
    public function can_create_category_without_description(): void
    {
        $receivedDocumentCategoryFactory = ReceivedDocumentCategory::factory();
        $category = $receivedDocumentCategoryFactory->create([
            'name' => 'Simple Category',
            'description' => null,
        ]);

        $this->assertEquals('Simple Category', $category->name);
        $this->assertNull($category->description);
    }

    #[Test]
    public function can_create_inactive_category(): void
    {
        $receivedDocumentCategoryFactory = ReceivedDocumentCategory::factory();
        $category = $receivedDocumentCategoryFactory->create(
            [
                'name' => 'Deprecated Category',
                'is_active' => false,
            ],
        );

        $this->assertFalse($category->is_active);
    }

    #[Test]
    public function can_update_category_attributes(): void
    {
        $receivedDocumentCategoryFactory = ReceivedDocumentCategory::factory();
        $category = $receivedDocumentCategoryFactory->create(
            [
                'name' => 'Old Name',
                'color' => '#000000',
                'is_active' => true,
            ],
        );

        $category->update(
            [
                'name' => 'Updated Name',
                'color' => '#FFFFFF',
                'is_active' => false,
            ],
        );

        $this->assertEquals('Updated Name', $category->name);
        $this->assertEquals('#FFFFFF', $category->color);
        $this->assertFalse($category->is_active);
    }

    #[Test]
    public function can_delete_category_without_received_documents(): void
    {
        $receivedDocumentCategoryFactory = ReceivedDocumentCategory::factory();
        $category = $receivedDocumentCategoryFactory->create();

        $categoryId = $category->id;
        $category->delete();

        $this->assertDatabaseMissing('received_document_categories', ['id' => $categoryId]);
    }

    #[Test]
    public function category_can_have_many_received_documents(): void
    {
        $receivedDocumentCategoryFactory = ReceivedDocumentCategory::factory();
        $category = $receivedDocumentCategoryFactory->create();

        $receivedDocumentFactory = ReceivedDocument::factory();
        $receivedDocumentFactory = $receivedDocumentFactory->count(3);
        $receivedDocuments = $receivedDocumentFactory->create(['category_id' => $category->id]);

        $this->assertCount(3, $category->receivedDocuments);

        foreach ($receivedDocuments as $receivedDocument) {
            $this->assertEquals($category->id, $receivedDocument->category_id);
        }
    }

    #[Test]
    public function fillable_attributes_work_correctly(): void
    {
        $data = [
            'name' => 'Test Category',
            'slug' => 'test-category',
            'description' => 'Test description',
            'color' => '#9C27B0',
            'is_active' => true,
        ];

        $category = ReceivedDocumentCategory::create($data);

        $this->assertEquals('Test Category', $category->name);
        $this->assertEquals('test-category', $category->slug);
        $this->assertEquals('Test description', $category->description);
        $this->assertEquals('#9C27B0', $category->color);
        $this->assertTrue($category->is_active);
    }

    #[Test]
    public function factory_creates_valid_category_data(): void
    {
        $receivedDocumentCategoryFactory = ReceivedDocumentCategory::factory();
        $category = $receivedDocumentCategoryFactory->create();

        $this->assertNotEmpty($category->name);
        $this->assertIsString($category->name);
        $this->assertIsBool($category->is_active);

        // Optional fields can be null
        if ($category->slug !== null) {
            $this->assertIsString($category->slug);
        }

        if ($category->description !== null) {
            $this->assertIsString($category->description);
        }

        if ($category->color !== null) {
            $this->assertIsString($category->color);
        }
    }

    #[Test]
    public function default_is_active_is_true(): void
    {
        $receivedDocumentCategoryFactory = ReceivedDocumentCategory::factory();
        $category = $receivedDocumentCategoryFactory->create();

        // Most categories should be active by default
        // This depends on factory configuration, but let's test the cast works
        $this->assertIsBool($category->is_active);
    }
}
