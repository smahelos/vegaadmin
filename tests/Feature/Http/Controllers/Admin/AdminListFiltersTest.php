<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\Models\Business;
use App\Models\Page;
use App\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Traits\CreatesAdminTestEnvironment;

/**
 * Contract of the select2 and simple list filters: the template renders the filter and its
 * value travels as the GET parameter named after the filter.
 */
class AdminListFiltersTest extends TestCase
{
    use CreatesAdminTestEnvironment;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpAdminTestEnvironment();
    }

    #[Test]
    public function select2_filter_renders_its_values_and_marks_the_active_one(): void
    {
        $this->actingAs($this->adminUser, 'backpack');
        $userFactory = User::factory();
        $owner = $userFactory->create(['name' => 'Owner ' . uniqid()]);

        $response = $this->get('/admin/business?user_id=' . $owner->id);

        $response->assertOk();
        $response->assertSee('data-select2-filter="user_id"', false);
        // the filters navbar only wires a filter that names its init function
        $response->assertSee('filter-init-function="billexInitSelect2Filter"', false);
        $response->assertSee(
            'data-placeholder="' . __('admin.general.select') . '"',
            false,
        );
        $response->assertSee(
            '<option value="' . $owner->id . '" selected>' . $owner->name . '</option>',
            false,
        );
    }

    #[Test]
    public function select2_filter_value_limits_the_search(): void
    {
        $this->actingAs($this->adminUser, 'backpack');
        $userFactory = User::factory();
        $owner = $userFactory->create();
        $businessFactory = Business::factory();
        $businessFactory->create(['user_id' => $owner->id]);
        $businessFactory->create();

        $httpResponse = $this->postJson('/admin/business/search?user_id=' . $owner->id, [
            'draw' => 1,
            'start' => 0,
            'length' => 10,
        ]);
        $httpResponse = $httpResponse->assertOk();
        $httpResponse->assertJsonPath('recordsFiltered', 1);
    }

    #[Test]
    public function simple_filter_renders_as_a_toggle(): void
    {
        $this->actingAs($this->adminUser, 'backpack');

        $response = $this->get('/admin/page?published=1');

        $response->assertOk();
        $response->assertSee('data-simple-filter="published"', false);
        $response->assertSee('filter-init-function="billexInitSimpleFilter"', false);
        $this->assertMatchesRegularExpression(
            '/filter-name="published"\s+filter-type="simple"\s+class="nav-item active"/',
            $response->getContent(),
        );
    }

    #[Test]
    public function simple_filter_limits_the_search(): void
    {
        $this->actingAs($this->adminUser, 'backpack');
        $pageFactory = Page::factory();
        $pageFactory->create(['published' => true]);
        $pageFactory->create(['published' => false]);
        $pageQuery = Page::query();
        $total = $pageQuery->count();
        $pageQuery->where('published', true);
        $published = $pageQuery->count();

        $httpResponse = $this->postJson('/admin/page/search?published=1', [
            'draw' => 1,
            'start' => 0,
            'length' => 10,
        ]);
        $httpResponse = $httpResponse->assertOk();
        $httpResponse = $httpResponse->assertJsonPath('recordsTotal', $total);
        $httpResponse->assertJsonPath('recordsFiltered', $published);
    }
}
