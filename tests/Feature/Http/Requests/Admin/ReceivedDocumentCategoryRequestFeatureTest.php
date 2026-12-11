<?php

namespace Tests\Feature\Http\Requests\Admin;

use App\Domain\User\Enums\Permission;
use App\Http\Requests\Admin\ReceivedDocumentCategoryRequest;
use App\Models\Permission as PermissionModel;
use App\Models\ReceivedDocumentCategory;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Traits\CreatesAdminTestEnvironment;

class ReceivedDocumentCategoryRequestFeatureTest extends TestCase
{
    use CreatesAdminTestEnvironment, WithFaker;

    protected function setUp(): void
    {
        parent::setUp();

        // Set up admin test environment with roles and permissions
        $this->setUpAdminTestEnvironment();
        $this->regularUser->givePermissionTo(
            PermissionModel::findByName(Permission::RECEIVED_DOCUMENT_VIEW->value, 'backpack'),
            PermissionModel::findByName(Permission::RECEIVED_DOCUMENT_CREATE->value, 'backpack'),
            PermissionModel::findByName(Permission::RECEIVED_DOCUMENT_UPDATE->value, 'backpack'),
        );
    }

    #[Test]
    public function validation_passes_with_valid_data(): void
    {
        $validData = [
            'name' => 'Test Category',
            'slug' => 'test-category',
            'color' => '#FF0000',
            'description' => 'Test description',
            'is_active' => true,
        ];

        $request = new ReceivedDocumentCategoryRequest;
        $validator = Validator::make($validData, $request->rules());

        $this->assertTrue($validator->passes());
    }

    #[Test]
    public function validation_fails_when_required_fields_missing(): void
    {
        $invalidData = [];

        $request = new ReceivedDocumentCategoryRequest;
        $validator = Validator::make($invalidData, $request->rules());

        $this->assertFalse($validator->passes());
        $errors = $validator->errors();
        $this->assertArrayHasKey('name', $errors->toArray());
        $this->assertArrayHasKey('slug', $errors->toArray());
    }

    #[Test]
    public function validation_fails_with_short_name(): void
    {
        $invalidData = [
            'name' => 'A',
            'slug' => 'test-category',
        ];

        $request = new ReceivedDocumentCategoryRequest;
        $validator = Validator::make($invalidData, $request->rules());

        $this->assertFalse($validator->passes());
        $errors = $validator->errors();
        $this->assertArrayHasKey('name', $errors->toArray());
    }

    #[Test]
    public function validation_fails_with_long_name(): void
    {
        $invalidData = [
            'name' => str_repeat('a', 256),
            'slug' => 'test-category',
        ];

        $request = new ReceivedDocumentCategoryRequest;
        $validator = Validator::make($invalidData, $request->rules());

        $this->assertFalse($validator->passes());
        $errors = $validator->errors();
        $this->assertArrayHasKey('name', $errors->toArray());
    }

    #[Test]
    public function validation_fails_with_duplicate_slug(): void
    {
        $receivedDocumentCategoryFactory = ReceivedDocumentCategory::factory();
        $receivedDocumentCategoryFactory->create(['slug' => 'existing-slug']);

        $invalidData = [
            'name' => 'Test Category',
            'slug' => 'existing-slug',
        ];

        $request = new ReceivedDocumentCategoryRequest;
        $validator = Validator::make($invalidData, $request->rules());

        $this->assertFalse($validator->passes());
        $errors = $validator->errors();
        $this->assertArrayHasKey('slug', $errors->toArray());
    }

    #[Test]
    public function validation_passes_with_same_slug_for_update(): void
    {
        $receivedDocumentCategoryFactory = ReceivedDocumentCategory::factory();
        $category = $receivedDocumentCategoryFactory->create(['slug' => 'existing-slug']);

        $validData = [
            'name' => 'Updated Category',
            'slug' => 'existing-slug',
        ];

        $request = new ReceivedDocumentCategoryRequest;
        // Mock the ID retrieval
        $request->merge(['id' => $category->id]);
        $validator = Validator::make($validData + ['id' => $category->id], $request->rules());

        $this->assertTrue($validator->passes());
    }

    #[Test]
    public function validation_passes_with_minimal_required_data(): void
    {
        $validData = [
            'name' => 'Minimal Category',
            'slug' => 'minimal-category',
        ];

        $request = new ReceivedDocumentCategoryRequest;
        $validator = Validator::make($validData, $request->rules());

        $this->assertTrue($validator->passes());
    }

    #[Test]
    public function validation_fails_with_invalid_boolean_is_active(): void
    {
        $invalidData = [
            'name' => 'Test Category',
            'slug' => 'test-category',
            'is_active' => 'invalid',
        ];

        $request = new ReceivedDocumentCategoryRequest;
        $validator = Validator::make($invalidData, $request->rules());

        $this->assertFalse($validator->passes());
        $errors = $validator->errors();
        $this->assertArrayHasKey('is_active', $errors->toArray());
    }

    #[Test]
    public function validation_passes_with_boolean_values_for_is_active(): void
    {
        $validData1 = [
            'name' => 'Test Category',
            'slug' => 'test-category',
            'is_active' => true,
        ];

        $validData2 = [
            'name' => 'Test Category 2',
            'slug' => 'test-category-2',
            'is_active' => false,
        ];

        $request = new ReceivedDocumentCategoryRequest;

        $validator1 = Validator::make($validData1, $request->rules());
        $validator2 = Validator::make($validData2, $request->rules());

        $this->assertTrue($validator1->passes());
        $this->assertTrue($validator2->passes());
    }

    #[Test]
    public function request_has_custom_attributes(): void
    {
        $request = new ReceivedDocumentCategoryRequest;
        $attributes = $request->attributes();

        $this->assertIsArray($attributes);
        $this->assertArrayHasKey('name', $attributes);
        $this->assertArrayHasKey('slug', $attributes);
        $this->assertArrayHasKey('color', $attributes);
        $this->assertArrayHasKey('description', $attributes);
    }

    #[Test]
    public function validation_fails_with_too_long_color(): void
    {
        $invalidData = [
            'name' => 'Test Category',
            'slug' => 'test-category',
            'color' => str_repeat('a', 51),
        ];

        $request = new ReceivedDocumentCategoryRequest;
        $validator = Validator::make($invalidData, $request->rules());

        $this->assertFalse($validator->passes());
        $errors = $validator->errors();
        $this->assertArrayHasKey('color', $errors->toArray());
    }
}
