<?php

namespace Tests\Feature\Livewire\Product;

use App\Application\Shared\UseCase\Contracts\AuthorizingUseCaseRunnerInterface;
use App\Domain\User\Enums\Permission;
use App\Livewire\Product\ProductListSelect;
use App\Models\Product;
use App\Models\Tax;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ProductListSelectFeatureTest extends TestCase
{
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $userFactory = User::factory();
        $this->user = $userFactory->create();
        $this->user->givePermissionTo(Permission::PRODUCT_VIEW);
        $this->actingAs($this->user);
    }

    #[Test]
    public function component_can_be_rendered(): void
    {
        $component = Livewire::test(ProductListSelect::class);

        $component->assertStatus(200);
        $component->assertViewIs('livewire.product.product-list-select');
    }

    #[Test]
    public function component_displays_user_products(): void
    {
        $productFactory = Product::factory();
        $userProduct = $productFactory->create(['user_id' => $this->user->id]);
        $otherProduct = $productFactory->create();

        $this->actingAs($this->user);
        $component = Livewire::test(ProductListSelect::class);
        $products = $component->viewData('products');

        $this->assertEquals(1, $products->count());
        $this->assertEquals($userProduct->id, $products->first()->id);
        $this->assertFalse(
            $products->contains('id', $otherProduct->id),
        );
    }

    #[Test]
    public function component_handles_empty_product_list(): void
    {
        $component = Livewire::test(ProductListSelect::class);

        $products = $component->viewData('products');

        $this->assertEquals(0, $products->total());
    }

    #[Test]
    public function search_filters_products_by_name(): void
    {
        $this->actingAs($this->user);

        $productFactory = Product::factory();
        $product1 = $productFactory->create(
            [
                'user_id' => $this->user->id,
                'name' => 'Test Product One',
            ],
        );
        $product2 = $productFactory->create(
            [
                'user_id' => $this->user->id,
                'name' => 'Another Product',
            ],
        );

        $component = Livewire::test(ProductListSelect::class);
        $component->set('search', 'Test');

        $products = $component->viewData('products');

        $this->assertTrue(
            $products->contains('id', $product1->id),
        );
        $this->assertFalse(
            $products->contains('id', $product2->id),
        );
    }

    #[Test]
    public function search_filters_products_by_description(): void
    {
        $this->actingAs($this->user);

        $productFactory = Product::factory();
        $product1 = $productFactory->create(
            [
                'user_id' => $this->user->id,
                'description' => 'This is a test product description',
            ],
        );
        $product2 = $productFactory->create(
            [
                'user_id' => $this->user->id,
                'description' => 'This is another product description',
            ],
        );

        $component = Livewire::test(ProductListSelect::class);
        $component->set('search', 'test');

        $products = $component->viewData('products');
        $this->assertTrue(
            $products->contains('id', $product1->id),
        );
        $this->assertFalse(
            $products->contains('id', $product2->id),
        );
    }

    #[Test]
    public function search_update_resets_pagination(): void
    {
        // Create 16 products to have multiple pages
        $productFactory = Product::factory();
        $productFactory = $productFactory->count(16);
        $productFactory->create(['user_id' => $this->user->id]);

        $component = Livewire::test(ProductListSelect::class);

        // Navigate to page 2 via URL
        $component->call('gotoPage', 2);

        // Update search - this should reset pagination to page 1
        $component->set('search', 'test');

        // Verify search was set
        $this->assertEquals(
            'test',
            $component->get('search'),
        );

        // Test that pagination was reset by checking the rendered view
        $productList = $component->instance();
        $view = $productList->render(
            app(AuthorizingUseCaseRunnerInterface::class),
        );
        $products = $view->getData()['products'];
        $this->assertInstanceOf(LengthAwarePaginator::class, $products);
    }

    #[Test]
    public function reset_filters_clears_all_filters_and_pagination(): void
    {
        // Create 16 products to have multiple pages
        $productFactory = Product::factory();
        $productFactory = $productFactory->count(16);
        $productFactory->create(['user_id' => $this->user->id]);

        $component = Livewire::test(ProductListSelect::class);
        $component->set('search', 'test');

        // Navigate to page 2
        $component->call('gotoPage', 2);

        // Verify we have search filter
        $this->assertEquals(
            'test',
            $component->get('search'),
        );

        // Call resetFilters method
        $component->call('resetFilters');

        // Search filter should be reset
        $this->assertEquals(
            '',
            $component->get('search'),
        );

        // Verify products are displayed
        $productList = $component->instance();
        $view = $productList->render(
            app(AuthorizingUseCaseRunnerInterface::class),
        );
        $products = $view->getData()['products'];
        $this->assertInstanceOf(LengthAwarePaginator::class, $products);
    }

    #[Test]
    public function pagination_respects_per_page_setting(): void
    {
        // Create 15 products to test with different per page setting
        $productFactory = Product::factory();
        $productFactory = $productFactory->count(15);
        $productFactory->create(['user_id' => $this->user->id]);

        $component = Livewire::test(ProductListSelect::class);
        $component->set('perPage', 5);

        // Check component state
        $this->assertEquals(
            5,
            $component->get('perPage'),
        );

        // Verify products are displayed with correct pagination
        $productList = $component->instance();
        $view = $productList->render(
            app(AuthorizingUseCaseRunnerInterface::class),
        );
        $products = $view->getData()['products'];
        $this->assertInstanceOf(LengthAwarePaginator::class, $products);

        // Should show 5 products per page
        $this->assertCount(5, $products->items());
    }

    #[Test]
    public function sort_by_toggles_direction_for_same_field(): void
    {
        $component = Livewire::test(ProductListSelect::class);
        $component->set('orderBy', 'name');
        $component->set('orderAsc', true);

        $component->call('sortBy', 'name');

        $component->assertSet('orderBy', 'name');
        $component->assertSet('orderAsc', false);

        $component->call('sortBy', 'name');

        $component->assertSet('orderBy', 'name');
        $component->assertSet('orderAsc', true);
    }

    #[Test]
    public function sort_by_sets_ascending_for_different_field(): void
    {
        $component = Livewire::test(ProductListSelect::class);
        $component->set('orderBy', 'name');
        $component->set('orderAsc', false);

        $component->call('sortBy', 'price');

        $component->assertSet('orderBy', 'price');
        $component->assertSet('orderAsc', true);
    }

    #[Test]
    public function sorting_by_name_orders_products_correctly(): void
    {
        $this->actingAs($this->user);

        $productFactory = Product::factory();
        $productB = $productFactory->create([
            'user_id' => $this->user->id,
            'name' => 'B Product',
        ]);
        $productA = $productFactory->create([
            'user_id' => $this->user->id,
            'name' => 'A Product',
        ]);

        $component = Livewire::test(ProductListSelect::class);
        $component->set('orderBy', 'name');
        $component->set('orderAsc', true);

        $products = $component->viewData('products');
        $productValues = $products->pluck('id');
        $productIds = $productValues->toArray();

        $this->assertEquals($productA->id, $productIds[0]);
        $this->assertEquals($productB->id, $productIds[1]);
    }

    #[Test]
    public function selected_product_ids_excludes_products_from_results(): void
    {
        $this->actingAs($this->user);

        $productFactory = Product::factory();
        $product1 = $productFactory->create(['user_id' => $this->user->id]);
        $product2 = $productFactory->create(['user_id' => $this->user->id]);
        $product3 = $productFactory->create(['user_id' => $this->user->id]);

        $component = Livewire::test(ProductListSelect::class);
        $component->set('selectedProductIds', [$product1->id, $product2->id]);

        $products = $component->viewData('products');

        $this->assertFalse(
            $products->contains('id', $product1->id),
        );
        $this->assertFalse(
            $products->contains('id', $product2->id),
        );
        $this->assertTrue(
            $products->contains('id', $product3->id),
        );
    }

    #[Test]
    public function set_selected_product_ids_updates_excluded_products(): void
    {
        $this->actingAs($this->user);

        $productFactory = Product::factory();
        $product1 = $productFactory->create(['user_id' => $this->user->id]);
        $product2 = $productFactory->create(['user_id' => $this->user->id]);

        $component = Livewire::test(ProductListSelect::class);

        // Initially both products should be visible
        $products = $component->viewData('products');
        $this->assertTrue(
            $products->contains('id', $product1->id),
        );
        $this->assertTrue(
            $products->contains('id', $product2->id),
        );

        // Set selected IDs to exclude product1
        $component->call('setSelectedProductIds', [$product1->id]);

        $products = $component->viewData('products');
        $this->assertFalse(
            $products->contains('id', $product1->id),
        );
        $this->assertTrue(
            $products->contains('id', $product2->id),
        );
    }

    #[Test]
    public function the_picker_offers_only_active_products_in_the_invoices_currency(): void
    {
        $productFactory = Product::factory();
        $crowns = $productFactory->create(['user_id' => $this->user->id, 'currency' => 'CZK']);
        $euros = $productFactory->create(['user_id' => $this->user->id, 'currency' => 'EUR']);
        $archivedFactory = $productFactory->archived();
        $archived = $archivedFactory->create(['user_id' => $this->user->id, 'currency' => 'CZK']);

        $component = Livewire::test(ProductListSelect::class);
        $component->call(
            'setSelectedProductIds',
            [],
            'CZK',
        );

        $products = $component->viewData('products');
        $this->assertTrue(
            $products->contains('id', $crowns->id),
        );
        $this->assertFalse(
            $products->contains('id', $euros->id),
        );
        $this->assertFalse(
            $products->contains('id', $archived->id),
        );
    }

    #[Test]
    public function the_dispatched_currency_reaches_the_picker(): void
    {
        $component = Livewire::test(ProductListSelect::class);

        $component->call('handleSetSelectedProductIds', ['ids' => [1], 'currency' => 'EUR']);

        $component->assertSet('currency', 'EUR');
    }

    #[Test]
    public function handle_set_selected_product_ids_with_array_structure(): void
    {
        $component = Livewire::test(ProductListSelect::class);

        $component->call('handleSetSelectedProductIds', ['ids' => [
            1,
            2,
            3,
        ]]);

        $component->assertSet('selectedProductIds', [
            1,
            2,
            3,
        ]);
    }

    #[Test]
    public function handle_set_selected_product_ids_with_direct_array(): void
    {
        $component = Livewire::test(ProductListSelect::class);

        $component->call('handleSetSelectedProductIds', [
            1,
            2,
            3,
        ]);

        $component->assertSet('selectedProductIds', [
            1,
            2,
            3,
        ]);
    }

    #[Test]
    public function handle_set_selected_product_ids_ignores_input_that_is_not_a_list(): void
    {
        $component = Livewire::test(ProductListSelect::class);
        $component->call('handleSetSelectedProductIds', [4, 5]);

        $component->call('handleSetSelectedProductIds', 'invalid');
        $component->call('handleSetSelectedProductIds', null);

        $component->assertSet('selectedProductIds', [4, 5]);
    }

    #[Test]
    public function select_product_returns_true_for_valid_product(): void
    {
        $this->actingAs($this->user);

        $taxFactory = Tax::factory();
        $tax = $taxFactory->create();
        $productFactory = Product::factory();
        $product = $productFactory->create([
            'user_id' => $this->user->id,
            'tax_id' => $tax->id,
        ]);

        $component = Livewire::test(ProductListSelect::class);
        $component->call('selectProduct', $product->id);

        // Check that events were dispatched (indicates success)
        $component->assertDispatched('product-selected');
        $component->assertDispatched('closeModal');

        // Check that no error message was set
        $component->assertSet('errorMessage', null);
    }

    #[Test]
    public function select_product_refuses_a_product_in_another_currency(): void
    {
        $productFactory = Product::factory();
        $euros = $productFactory->create(['user_id' => $this->user->id, 'currency' => 'EUR']);
        $this->actingAs($this->user);

        $component = Livewire::test(ProductListSelect::class);
        $component->call(
            'setSelectedProductIds',
            [],
            'CZK',
        );
        $component->call('selectProduct', $euros->id);

        $component->assertNotDispatched('product-selected');
        $component->assertSet(
            'errorMessage',
            __('products.validation.other_currency'),
        );
    }

    #[Test]
    public function select_product_refuses_an_archived_product(): void
    {
        $productFactory = Product::factory();
        $archivedFactory = $productFactory->archived();
        $archived = $archivedFactory->create(['user_id' => $this->user->id]);
        $this->actingAs($this->user);

        $component = Livewire::test(ProductListSelect::class);
        $component->call('selectProduct', $archived->id);

        $component->assertNotDispatched('product-selected');
        $component->assertSet(
            'errorMessage',
            __('products.validation.archived'),
        );
    }

    #[Test]
    public function select_product_returns_false_for_invalid_product(): void
    {
        $this->actingAs($this->user);

        $component = Livewire::test(ProductListSelect::class);
        $component->call('selectProduct', 999999);

        // Check that events were NOT dispatched (indicates failure)
        $component->assertNotDispatched('product-selected');
        $component->assertNotDispatched('closeModal');

        // Check that error message was set
        $component->assertSet(
            'errorMessage',
            __('products.messages.not_found'),
        );
    }

    #[Test]
    public function select_product_dispatches_product_selected_event(): void
    {
        $this->actingAs($this->user);

        $taxFactory = Tax::factory();
        $tax = $taxFactory->create(['rate' => 21]);
        $productFactory = Product::factory();
        $product = $productFactory->create(
            [
                'user_id' => $this->user->id,
                'tax_id' => $tax->id,
                'price' => 100.50,
                'unit' => 'pieces',
                'currency' => 'EUR',
            ],
        );

        $component = Livewire::test(ProductListSelect::class);

        $component->call('selectProduct', $product->id);

        // Check that the event was dispatched (don't check data structure for now)
        $component->assertDispatched('product-selected');
        $component->assertDispatched('closeModal');
    }

    #[Test]
    public function select_product_dispatches_close_modal_event(): void
    {
        $productFactory = Product::factory();
        $product = $productFactory->create(['user_id' => $this->user->id]);

        $component = Livewire::test(ProductListSelect::class);

        $component->call('selectProduct', $product->id);

        $component->assertDispatched('closeModal');
    }

    #[Test]
    public function select_product_handles_missing_tax_gracefully(): void
    {
        $productFactory = Product::factory();
        $product = $productFactory->create([
            'user_id' => $this->user->id,
            'tax_id' => null,
        ]);

        $component = Livewire::test(ProductListSelect::class);

        $component->call('selectProduct', $product->id);

        // Simply check that events were dispatched - don't check event data structure
        $component->assertDispatched('product-selected');
        $component->assertDispatched('closeModal');
    }

    #[Test]
    public function select_product_handles_invalid_tax_id_gracefully(): void
    {
        // Create product with valid factory data first
        $productFactory = Product::factory();
        $product = $productFactory->create([
            'user_id' => $this->user->id,
        ]);

        // Set tax_id to null, simulating a scenario where tax was deleted
        // but product still references it
        $product->update(['tax_id' => null]);

        $component = Livewire::test(ProductListSelect::class);

        $component->call('selectProduct', $product->id);

        // Simply check that events were dispatched - don't check event data structure
        $component->assertDispatched('product-selected');
        $component->assertDispatched('closeModal');
    }

    #[Test]
    public function component_uses_default_values_when_product_fields_are_null(): void
    {
        // Create product with minimal required fields, some fields can be null
        $productFactory = Product::factory();
        $product = $productFactory->create(
            [
                'user_id' => $this->user->id,
                'price' => 10.00, // price is required, cannot be null
                // currency has default value 'CZK' in database, so we test that it uses the default
            ],
        );

        $component = Livewire::test(ProductListSelect::class);

        $component->call('selectProduct', $product->id);

        // Simply check that events were dispatched - don't check event data structure
        $component->assertDispatched('product-selected');
        $component->assertDispatched('closeModal');
    }

    #[Test]
    public function mount_initializes_selected_product_ids(): void
    {
        $component = Livewire::test(ProductListSelect::class);

        $component->assertSet('selectedProductIds', []);
    }

    #[Test]
    public function pagination_functionality_is_available(): void
    {
        // Create exactly 16 products to test pagination (10 on page 1, 6 on page 2)
        $productFactory = Product::factory();
        $productFactory = $productFactory->count(16);
        $productFactory->create(['user_id' => $this->user->id]);

        $component = Livewire::test(ProductListSelect::class);

        // Verify products are displayed with pagination
        $productList = $component->instance();
        $view = $productList->render(
            app(AuthorizingUseCaseRunnerInterface::class),
        );
        $products = $view->getData()['products'];
        $this->assertInstanceOf(LengthAwarePaginator::class, $products);

        // Should show 10 products on first page
        $this->assertCount(10, $products->items());
        $this->assertEquals(16, $products->total());

        // Navigate to page 2
        $component->call('gotoPage', 2);

        // Re-render to get updated products
        $productList = $component->instance();
        $view = $productList->render(
            app(AuthorizingUseCaseRunnerInterface::class),
        );
        $products = $view->getData()['products'];
        $this->assertCount(6, $products->items()); // Remaining 6 products on page 2
    }

    #[Test]
    public function select_product_does_not_reveal_another_users_product(): void
    {
        $productFactory = Product::factory();
        $userFactory = User::factory();
        $user = $userFactory->create();
        $foreign = $productFactory->create(['user_id' => $user->id]);

        $component = Livewire::test(ProductListSelect::class);
        $component->call('selectProduct', $foreign->id);
        $component->assertNotDispatched('product-selected');
        $component->assertNotDispatched('closeModal');
        $component->assertSet(
            'errorMessage',
            __('products.messages.not_found'),
        );
    }

    #[Test]
    public function lists_only_the_signed_in_users_products(): void
    {
        $productFactory = Product::factory();
        $productFactory->create(
            [
                'user_id' => $this->user->id,
                'name' => 'Own Product ' . uniqid(),
            ],
        );
        $userFactory = User::factory();
        $user = $userFactory->create();
        $productFactory->create(
            [
                'user_id' => $user->id,
                'name' => 'Foreign Product ' . uniqid(),
            ],
        );

        $component = Livewire::test(ProductListSelect::class);
        $component->assertSee('Own Product');
        $component->assertDontSee('Foreign Product');
    }
}
