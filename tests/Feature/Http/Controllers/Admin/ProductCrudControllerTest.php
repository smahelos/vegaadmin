<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\Domain\User\Enums\Permission;
use App\Models\Permission as PermissionModel;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;
use Tests\Traits\CreatesAdminTestEnvironment;

class ProductCrudControllerTest extends TestCase
{
    use CreatesAdminTestEnvironment;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpAdminTestEnvironment();
        $this->regularUser->givePermissionTo(
            PermissionModel::findByName(Permission::PRODUCT_VIEW->value, 'backpack'),
            PermissionModel::findByName(Permission::PRODUCT_CREATE->value, 'backpack'),
            PermissionModel::findByName(Permission::PRODUCT_UPDATE->value, 'backpack'),
        );
    }

    #[Test]
    public function create_form_offers_product_categories(): void
    {
        $this->actingAs($this->adminUser, 'backpack');
        $productCategoryFactory = ProductCategory::factory();
        $category = $productCategoryFactory->create(['name' => 'Category ' . uniqid()]);

        $response = $this->get('/admin/product/create');

        $response->assertOk();
        $response->assertSee('<option value="' . $category->id . '"', false);
        $response->assertSee($category->name);
    }

    #[Test]
    public function create_form_names_the_currencies(): void
    {
        $this->actingAs($this->adminUser, 'backpack');

        $response = $this->get('/admin/product/create');

        $response->assertOk();
        $this->assertMatchesRegularExpression(
            '/<option value="CZK"[^>]*>CZK – \\p{L}/u',
            (string) $response->getContent(),
        );
    }

    #[Test]
    public function store_creates_the_product_for_the_chosen_owner(): void
    {
        $this->actingAs($this->adminUser, 'backpack');
        $name = 'Product ' . uniqid();

        $httpResponse = $this->post(
            '/admin/product',
            [
                'name' => $name,
                'user_id' => $this->regularUser->id,
                'price' => 100,
                'currency' => 'CZK',
            ],
        );
        $httpResponse = $httpResponse->assertSessionHasNoErrors();
        $httpResponse->assertRedirect();

        $this->assertDatabaseHas('products', ['name' => $name, 'user_id' => $this->regularUser->id]);
    }

    #[Test]
    public function store_answers_an_ajax_request_with_json(): void
    {
        $this->actingAs($this->adminUser, 'backpack');
        $name = 'Product ' . uniqid();

        $httpResponse = $this->post(
            '/admin/product',
            [
                'name' => $name,
                'user_id' => $this->regularUser->id,
                'price' => 100,
                'currency' => 'CZK',
            ],
            ['X-Requested-With' => 'XMLHttpRequest'],
        );

        $httpResponse->assertOk();
        $this->assertDatabaseHas('products', ['name' => $name]);
    }

    #[Test]
    public function update_keeps_the_owner_whatever_the_form_sends(): void
    {
        $this->actingAs($this->adminUser, 'backpack');
        $productFactory = Product::factory();
        $product = $productFactory->create(['user_id' => $this->regularUser->id]);
        $name = 'Renamed ' . uniqid();

        $httpResponse = $this->put(
            '/admin/product/' . $product->id,
            [
                'id' => $product->id,
                'name' => $name,
                'user_id' => $this->adminUser->id,
                'price' => 100,
                'currency' => 'CZK',
            ],
        );
        $httpResponse->assertSessionHasNoErrors();

        $this->assertDatabaseHas(
            'products',
            [
                'id' => $product->id,
                'name' => $name,
                'user_id' => $this->regularUser->id,
            ],
        );
    }

    #[Test]
    public function store_requires_an_owner(): void
    {
        $this->actingAs($this->adminUser, 'backpack');

        $httpResponse = $this->post(
            '/admin/product',
            [
                'name' => 'Product ' . uniqid(),
                'price' => 100,
                'currency' => 'CZK',
            ],
        );

        $httpResponse->assertSessionHasErrors('user_id');
    }

    #[Test]
    public function an_owner_without_a_plan_role_gets_no_product_whatever_the_admin_may_do(): void
    {
        $this->actingAs($this->adminUser, 'backpack');
        $userFactory = User::factory();
        $owner = $userFactory->create();
        $name = 'Product ' . uniqid();

        $httpResponse = $this->post(
            '/admin/product',
            [
                'name' => $name,
                'user_id' => $owner->id,
                'price' => 100,
                'currency' => 'CZK',
            ],
        );

        // The gate checks the owner's own product.create, which needs a plan role
        $httpResponse->assertForbidden();
        $this->assertDatabaseMissing('products', ['name' => $name]);
    }

    #[Test]
    public function an_admin_updates_a_product_and_its_owner_stays(): void
    {
        $this->actingAs($this->adminUser, 'backpack');
        $userFactory = User::factory();
        $owner = $userFactory->create();
        $owner->assignRole(
            Role::findByName('frontend_user', 'web'),
        );
        $other = $userFactory->create();
        $productFactory = Product::factory();
        $product = $productFactory->create(['user_id' => $owner->id]);

        $httpResponse = $this->put(
            '/admin/product/' . $product->id,
            [
                'id' => $product->id,
                'name' => 'Renamed by the admin',
                'user_id' => $other->id,
                'price' => 100,
                'currency' => 'CZK',
            ],
        );

        $httpResponse->assertRedirect();
        $this->assertDatabaseHas(
            'products',
            [
                'id' => $product->id,
                'name' => 'Renamed by the admin',
                'user_id' => $owner->id,
            ],
        );
    }

    #[Test]
    public function an_admin_archives_and_restores_a_product(): void
    {
        $userFactory = User::factory();
        $owner = $userFactory->create();
        $owner->assignRole(
            Role::findByName('frontend_user', 'web'),
        );
        $productFactory = Product::factory();
        $product = $productFactory->create(['user_id' => $owner->id]);
        $this->actingAs($this->adminUser, 'backpack');

        $response = $this->post(
            route('admin.products.archive', ['id' => $product->id]),
        );
        $response->assertRedirect();
        $product->refresh();
        $this->assertNotNull($product->archived_at);

        $response = $this->post(
            route('admin.products.restore', ['id' => $product->id]),
        );
        $response->assertRedirect();
        $product->refresh();
        $this->assertNull($product->archived_at);
    }

    #[Test]
    public function archiving_and_restoring_need_their_permissions(): void
    {
        $productFactory = Product::factory();
        $product = $productFactory->create();
        $this->actingAs($this->regularUser, 'backpack');

        foreach (['admin.products.archive', 'admin.products.restore'] as $routeName) {
            $response = $this->post(
                route($routeName, ['id' => $product->id]),
            );
            $response->assertForbidden();
        }
        $this->assertModelExists($product);
    }

    #[Test]
    public function the_admin_offers_no_product_delete(): void
    {
        $productFactory = Product::factory();
        $product = $productFactory->create();
        $this->actingAs($this->adminUser, 'backpack');

        $response = $this->deleteJson('/admin/product/' . $product->id);

        $response->assertStatus(405);
        $this->assertModelExists($product);
    }
}
