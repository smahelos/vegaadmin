<?php

namespace Tests\Feature\Http\Controllers\Admin;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Traits\CreatesAdminTestEnvironment;

/**
 * Billex's select2-based fields (select2, select2_from_array, select2_from_ajax, relationship)
 * render a select initialized by the shared select2 initializers.
 */
class AdminSelect2FieldsTest extends TestCase
{
    use CreatesAdminTestEnvironment;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpAdminTestEnvironment();
    }

    #[Test]
    public function select2_from_array_fields_use_select2(): void
    {
        $this->actingAs($this->adminUser, 'backpack');

        $httpResponse = $this->get('/admin/business/create');
        $httpResponse = $httpResponse->assertOk();
        $content = $httpResponse->getContent();

        $this->assertSelect2Field(
            $content,
            'user_id',
            'bpFieldInitBillexSelect2',
        );
        $this->assertStringContainsString('packages/select2/dist/js/select2.full.min.js', $content);
    }

    #[Test]
    public function select2_and_select2_from_ajax_fields_use_select2(): void
    {
        $this->actingAs($this->adminUser, 'backpack');

        $httpResponse = $this->get('/admin/subscription/create');
        $httpResponse = $httpResponse->assertOk();
        $content = $httpResponse->getContent();

        $this->assertSelect2Field(
            $content,
            'subscription_plan_id',
            'bpFieldInitBillexSelect2',
        );
        $this->assertSelect2Field(
            $content,
            'user_id',
            'bpFieldInitBillexSelect2Ajax',
        );
        $this->assertStringContainsString(
            'data-source="' . url('api/admin/user/search') . '"',
            $content,
        );
        $this->assertStringContainsString('data-minimum-input-length="2"', $content);
    }

    private function assertSelect2Field(
        string $content,
        string $name,
        string $initFunction,
    ): void {
        $this->assertMatchesRegularExpression(
            '/<select[^>]*name="' . preg_quote($name, '/') . '"[^>]*data-init-function="' . $initFunction . '"/s',
            $content,
            "Field {$name} is not a select initialized by {$initFunction}",
        );
    }
}
