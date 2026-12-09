<?php

namespace Tests\Feature\Livewire\Product;

use App\Domain\Product\Exceptions\ProductNotFoundException;
use App\Domain\User\Enums\Permission;
use App\Livewire\Product\ProductList;
use App\Models\Product;
use App\Models\RoleLimit;
use App\Models\User;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ProductListFeatureTest extends TestCase
{
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $userFactory = User::factory();
        $this->user = $userFactory->create();
        $this->user->givePermissionTo(Permission::PRODUCT_VIEW);
    }

    #[Test]
    public function component_can_be_rendered(): void
    {
        $this->actingAs($this->user);

        $component = Livewire::test(ProductList::class);

        $component->assertStatus(200);
    }

    #[Test]
    public function component_displays_user_products_only(): void
    {
        $userFactory = User::factory();
        $otherUser = $userFactory->create();

        $productFactory = Product::factory();
        $userProduct = $productFactory->create(['user_id' => $this->user->id]);
        $otherUserProduct = $productFactory->create(['user_id' => $otherUser->id]);

        $this->actingAs($this->user);

        $component = Livewire::test(ProductList::class);
        $products = $component->viewData('products');

        $this->assertEquals(1, $products->count());
        $this->assertEquals($userProduct->id, $products->first()->id);
    }

    #[Test]
    public function product_name_links_to_the_detail_without_update_permission(): void
    {
        $productFactory = Product::factory();
        $product = $productFactory->create(['user_id' => $this->user->id]);

        $this->actingAs($this->user);

        $component = Livewire::test(ProductList::class);
        $application = app();
        $url = route(
            'frontend.product.show',
            ['id' => $product->id, 'locale' => $application->getLocale()],
        );
        $this->assertMatchesRegularExpression(
            '#<a [^>]*href="' . preg_quote(
                e($url),
                '#',
            ) . '"[^>]*>\s*' . preg_quote(
                e($product->name),
                '#',
            ) . '\s*</a>#',
            $component->html(),
        );
    }

    #[Test]
    public function component_handles_search_by_name(): void
    {
        $productFactory = Product::factory();
        $product1 = $productFactory->create(
            [
                'user_id' => $this->user->id,
                'name' => 'Awesome Product',
            ],
        );

        $product2 = $productFactory->create(
            [
                'user_id' => $this->user->id,
                'name' => 'Different Item',
            ],
        );

        $this->actingAs($this->user);

        $component = Livewire::test(ProductList::class);
        $component->set('search', 'Awesome');

        $products = $component->viewData('products');
        $this->assertEquals(1, $products->count());
        $this->assertEquals($product1->id, $products->first()->id);
    }

    #[Test]
    public function component_handles_search_by_description(): void
    {
        $productFactory = Product::factory();
        $product1 = $productFactory->create(
            [
                'user_id' => $this->user->id,
                'name' => 'Product A',
                'description' => 'This is an awesome product with great features',
            ],
        );

        $product2 = $productFactory->create(
            [
                'user_id' => $this->user->id,
                'name' => 'Product B',
                'description' => 'This is a different product',
            ],
        );

        $this->actingAs($this->user);

        $component = Livewire::test(ProductList::class);
        $component->set('search', 'awesome');

        $products = $component->viewData('products');
        $this->assertEquals(1, $products->count());
        $this->assertEquals($product1->id, $products->first()->id);
    }

    #[Test]
    public function the_list_shows_active_products_and_the_archive_the_archived_ones(): void
    {
        $productFactory = Product::factory();
        $activeProduct = $productFactory->create(['user_id' => $this->user->id]);
        $archivedFactory = $productFactory->archived();
        $archivedProduct = $archivedFactory->create(['user_id' => $this->user->id]);

        $this->actingAs($this->user);

        $component = Livewire::test(ProductList::class);
        $products = $component->viewData('products');
        $this->assertSame(
            [$activeProduct->id],
            array_column($products->items(), 'id'),
        );

        $component->call('showArchived', true);
        $products = $component->viewData('products');
        $this->assertSame(
            [$archivedProduct->id],
            array_column($products->items(), 'id'),
        );
    }

    #[Test]
    public function archiving_a_product_moves_it_to_the_archive(): void
    {
        $this->user->givePermissionTo(Permission::PRODUCT_ARCHIVE);
        $productFactory = Product::factory();
        $product = $productFactory->create(['user_id' => $this->user->id]);
        $this->actingAs($this->user);

        $component = Livewire::test(ProductList::class);
        $component->call('askArchive', $product->id);
        $component->call('archive');

        $component->assertSet(
            'successMessage',
            __('products.messages.archived'),
        );
        $product->refresh();
        $this->assertNotNull($product->archived_at);
        $products = $component->viewData('products');
        $this->assertSame(0, $products->total());
    }

    #[Test]
    public function a_message_disappears_when_the_list_changes(): void
    {
        $this->user->givePermissionTo(Permission::PRODUCT_ARCHIVE);
        $productFactory = Product::factory();
        $productFactory = $productFactory->count(12);
        $products = $productFactory->create(['user_id' => $this->user->id]);
        $this->actingAs($this->user);

        $component = Livewire::test(ProductList::class);
        $component->call('askArchive', $products[0]->id);
        $component->call('archive');
        $component->call('gotoPage', 2);
        $component->assertSet('successMessage', null);

        $component->call('askArchive', $products[1]->id);
        $component->call('archive');
        $component->call('showArchived', true);
        $component->assertSet('successMessage', null);
    }

    #[Test]
    public function cancelling_the_archive_dialog_keeps_the_product(): void
    {
        $this->user->givePermissionTo(Permission::PRODUCT_ARCHIVE);
        $productFactory = Product::factory();
        $product = $productFactory->create(['user_id' => $this->user->id]);
        $this->actingAs($this->user);

        $component = Livewire::test(ProductList::class);
        $component->call('askArchive', $product->id);
        $component->assertSee(
            __('products.messages.confirm_archive'),
        );
        $component->call('cancelArchive');

        $component->assertSet('archiving', null);
        $component->assertDontSee(
            __('products.messages.confirm_archive'),
        );
        $product->refresh();
        $this->assertNull($product->archived_at);
    }

    #[Test]
    public function the_client_cannot_choose_the_product_the_dialog_archives(): void
    {
        $this->user->givePermissionTo(Permission::PRODUCT_ARCHIVE);
        $this->actingAs($this->user);

        $component = Livewire::test(ProductList::class);

        $this->expectException(CannotUpdateLockedPropertyException::class);
        $component->set('archiving', 1);
    }

    #[Test]
    public function archiving_the_only_row_of_the_last_page_shows_the_previous_page(): void
    {
        $this->user->givePermissionTo(Permission::PRODUCT_ARCHIVE);
        $productFactory = Product::factory();
        $productFactory = $productFactory->count(11);
        $productFactory->create(['user_id' => $this->user->id]);
        $this->actingAs($this->user);

        $component = Livewire::test(ProductList::class);
        $component->call('gotoPage', 2);
        $products = $component->viewData('products');
        $lastRow = $products->items()[0];
        $component->call('askArchive', $lastRow->id);
        $component->call('archive');

        $component->assertSet('paginators.page', 1);
        $products = $component->viewData('products');
        $this->assertCount(10, $products->items());
    }

    #[Test]
    public function archiving_a_product_updates_the_shown_usage(): void
    {
        $this->user->givePermissionTo([Permission::PRODUCT_ARCHIVE, Permission::PRODUCT_CREATE]);
        $this->user->assignRole(
            $this->roleWithProductLimit(2),
        );
        $productFactory = Product::factory();
        $productFactory = $productFactory->count(2);
        $products = $productFactory->create(['user_id' => $this->user->id]);
        $this->actingAs($this->user);

        $component = Livewire::test(ProductList::class);
        $component->assertSee('2 / 2');
        $component->call('askArchive', $products[0]->id);
        $component->call('archive');

        $component->assertSee('1 / 2');
    }

    #[Test]
    public function restoring_a_product_brings_it_back_within_the_limit(): void
    {
        $this->user->givePermissionTo(Permission::PRODUCT_RESTORE);
        $this->user->assignRole(
            $this->roleWithProductLimit(1),
        );
        $productFactory = Product::factory();
        $archivedFactory = $productFactory->archived();
        $product = $archivedFactory->create(['user_id' => $this->user->id]);
        $this->actingAs($this->user);

        $component = Livewire::test(ProductList::class);
        $component->call('restore', $product->id);

        $component->assertSet(
            'successMessage',
            __('products.messages.restored'),
        );
        $product->refresh();
        $this->assertNull($product->archived_at);
    }

    #[Test]
    public function restoring_a_product_over_the_limit_is_refused(): void
    {
        $this->user->givePermissionTo(Permission::PRODUCT_RESTORE);
        $this->user->assignRole(
            $this->roleWithProductLimit(1),
        );
        $productFactory = Product::factory();
        $productFactory->create(['user_id' => $this->user->id]);
        $archivedFactory = $productFactory->archived();
        $product = $archivedFactory->create(['user_id' => $this->user->id]);
        $this->actingAs($this->user);

        $component = Livewire::test(ProductList::class);
        $component->call('restore', $product->id);

        $component->assertSet(
            'errorMessage',
            __('products.messages.limit_exceeded', ['limit' => 1]),
        );
        $product->refresh();
        $this->assertNotNull($product->archived_at);
    }

    #[Test]
    public function archiving_needs_the_permission(): void
    {
        $productFactory = Product::factory();
        $product = $productFactory->create(['user_id' => $this->user->id]);
        $this->actingAs($this->user);

        $component = Livewire::test(ProductList::class);
        $component->call('askArchive', $product->id);

        $component->assertForbidden();
        $product->refresh();
        $this->assertNull($product->archived_at);
    }

    #[Test]
    public function archiving_does_not_reach_the_product_of_another_user(): void
    {
        $this->user->givePermissionTo(Permission::PRODUCT_ARCHIVE);
        $productFactory = Product::factory();
        $product = $productFactory->create();
        $this->actingAs($this->user);

        $component = Livewire::test(ProductList::class);

        try {
            $component->call('askArchive', $product->id);
            $component->call('archive');
            $this->fail('Another user\'s product was archived');
        } catch (ProductNotFoundException) {
            $product->refresh();
            $this->assertNull($product->archived_at);
        }
    }

    #[Test]
    public function sort_by_toggles_order_direction_for_same_field(): void
    {
        $productFactory = Product::factory();
        $productFactory = $productFactory->count(3);
        $productFactory->create(['user_id' => $this->user->id]);

        $this->actingAs($this->user);

        $component = Livewire::test(ProductList::class);
        $component->set('orderBy', 'name');
        $component->set('orderAsc', true);

        $component->call('sortBy', 'name');

        $component->assertSet('orderBy', 'name');
        $component->assertSet('orderAsc', false);
    }

    #[Test]
    public function sort_by_sets_new_field_with_ascending_order(): void
    {
        $productFactory = Product::factory();
        $productFactory = $productFactory->count(3);
        $productFactory->create(['user_id' => $this->user->id]);

        $this->actingAs($this->user);

        $component = Livewire::test(ProductList::class);
        $component->set('orderBy', 'created_at');
        $component->set('orderAsc', false);

        $component->call('sortBy', 'name');

        $component->assertSet('orderBy', 'name');
        $component->assertSet('orderAsc', true);
    }

    #[Test]
    public function component_handles_special_invoices_sorting(): void
    {
        $productFactory = Product::factory();
        $product1 = $productFactory->create(['user_id' => $this->user->id]);
        $product2 = $productFactory->create(['user_id' => $this->user->id]);

        $this->actingAs($this->user);

        $component = Livewire::test(ProductList::class);
        $component->call('sortBy', 'invoices');

        $component->assertSet('orderBy', 'invoices');
        $component->assertSet('orderAsc', true);

        $products = $component->viewData('products');
        $this->assertIsArray($products->first()->invoices);
    }

    #[Test]
    public function updating_search_resets_pagination(): void
    {
        $this->actingAs($this->user);
        $productFactory = Product::factory();
        $productFactory = $productFactory->count(16);
        $productFactory->create(['user_id' => $this->user->id]);

        $component = Livewire::test(ProductList::class);
        $component->call('gotoPage', 2);
        $component->assertSet('paginators.page', 2);
        $component->set('search', 'test');
        $component->assertSet('paginators.page', 1);
    }

    #[Test]
    public function showing_the_archive_resets_pagination(): void
    {
        $this->actingAs($this->user);
        $productFactory = Product::factory();
        $productFactory = $productFactory->count(16);
        $productFactory->create(['user_id' => $this->user->id]);

        $component = Livewire::test(ProductList::class);
        $component->call('gotoPage', 2);
        $component->assertSet('paginators.page', 2);
        $component->call('showArchived', true);
        $component->assertSet('paginators.page', 1);
    }

    #[Test]
    public function reset_filters_clears_all_filters_and_pagination(): void
    {
        $this->actingAs($this->user);
        $productFactory = Product::factory();
        $productFactory = $productFactory->count(16);
        $productFactory->create(['user_id' => $this->user->id]);

        $component = Livewire::test(ProductList::class);
        $component->set('search', 'test');
        $component->call('gotoPage', 2);
        $component->call('resetFilters');
        $component->assertSet('search', '');
        $component->assertSet('paginators.page', 1);
    }

    #[Test]
    public function component_displays_empty_state_when_no_products(): void
    {
        $this->actingAs($this->user);

        $component = Livewire::test(ProductList::class);

        $products = $component->viewData('products');
        $this->assertSame(0, $products->total());
    }

    private function roleWithProductLimit(int $limit): Role
    {
        $role = Role::create(['name' => 'products-' . uniqid(), 'guard_name' => 'web']);
        RoleLimit::create(['role_id' => $role->id, 'products' => $limit]);

        return $role;
    }

    #[Test]
    public function component_requires_authentication(): void
    {
        // Test that component works when authenticated
        $this->actingAs($this->user);
        $component = Livewire::test(ProductList::class);
        $component->assertStatus(200);

        $auth = auth();
        $auth->logout();

        $component = Livewire::test(ProductList::class);
        $component->assertStatus(403);
    }

    #[Test]
    public function component_uses_correct_view(): void
    {
        $this->actingAs($this->user);

        $component = Livewire::test(ProductList::class);

        $component->assertViewIs('livewire.product.product-list');
    }

    #[Test]
    public function component_passes_correct_data_to_view(): void
    {
        $productFactory = Product::factory();
        $productFactory->create(['user_id' => $this->user->id]);

        $this->actingAs($this->user);

        $component = Livewire::test(ProductList::class);

        $products = $component->viewData('products');
        $this->assertSame(1, $products->total());
    }

    #[Test]
    public function component_counts_invoices_for_each_product(): void
    {
        $productFactory = Product::factory();
        $product = $productFactory->create(['user_id' => $this->user->id]);

        $this->actingAs($this->user);

        $component = Livewire::test(ProductList::class);
        $products = $component->viewData('products');

        $this->assertSame([], $products->first()->invoices);
    }

    #[Test]
    public function component_applies_search_filter(): void
    {
        $productFactory = Product::factory();
        $productFactory->create(
            [
                'user_id' => $this->user->id,
                'name' => 'Matching Product',
            ],
        );

        $productFactory->create(
            [
                'user_id' => $this->user->id,
                'name' => 'Different Product',
            ],
        );

        $this->actingAs($this->user);

        $component = Livewire::test(ProductList::class);
        $component->set('search', 'Matching');

        $products = $component->viewData('products');
        $this->assertEquals(1, $products->count());
        $this->assertStringContainsString('Matching', $products->first()->name);
    }

    #[Test]
    public function component_preserves_url_state(): void
    {
        $productFactory = Product::factory();
        $productFactory = $productFactory->archived();
        $productFactory = $productFactory->count(11);
        $productFactory->create(
            [
                'user_id' => $this->user->id,
                'name' => 'test product',
            ],
        );
        $this->actingAs($this->user);

        $component = Livewire::test(ProductList::class);
        $component->set('search', 'test');
        $component->set('archived', true);
        $component->set('orderBy', 'name');
        $component->set('orderAsc', true);
        $component->call('gotoPage', 2);

        $component->assertSet('search', 'test');
        $component->assertSet('archived', true);
        $component->assertSet('orderBy', 'name');
        $component->assertSet('orderAsc', true);
        $component->assertSet('paginators.page', 2);
    }

    #[Test]
    public function component_handles_an_empty_search(): void
    {
        $productFactory = Product::factory();
        $productFactory = $productFactory->count(2);
        $productFactory->create(['user_id' => $this->user->id]);

        $this->actingAs($this->user);

        $component = Livewire::test(ProductList::class);
        $component->set('search', '');

        $products = $component->viewData('products');
        $this->assertEquals(2, $products->count());
    }
}
