<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Admin;

use App\Application\Analytics\DTO\AdminDashboardDTO;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Models\Business;
use App\Models\Contact;
use App\Models\Invoice;
use App\Models\VatLine;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Traits\CreatesAdminTestEnvironment;

final class AdminDashboardPartiesTest extends TestCase
{
    use CreatesAdminTestEnvironment;

    #[Test]
    public function dashboard_counts_only_active_businesses_and_contacts_and_links_to_business_creation(): void
    {
        $this->setUpAdminTestEnvironment();
        $businessFactory = Business::factory();
        $businessFactory->create(['user_id' => $this->regularUser->id]);
        $businessFactory->create(
            ['user_id' => $this->regularUser->id, 'archived_at' => now()],
        );
        $contactFactory = Contact::factory();
        $contactFactory->create(['user_id' => $this->regularUser->id]);
        $contactFactory->create(
            ['user_id' => $this->regularUser->id, 'archived_at' => now()],
        );
        $httpClient = $this->actingAs($this->adminUser, 'backpack');
        $httpResponse = $httpClient->get('/admin/dashboard');
        $httpResponse = $httpResponse->assertOk();
        $httpResponse = $httpResponse->assertViewHas(
            'dashboard',
            fn (AdminDashboardDTO $dashboard): bool => $dashboard->statistics->businessCount === 1
                && $dashboard->statistics->contactCount === 1
                && $dashboard->statistics->recentContactCount === 1,
        );
        $httpResponse = $httpResponse->assertSee(
            backpack_url('business/create'),
        );
        $httpResponse->assertDontSee(
            backpack_url('client/create'),
        );
    }

    #[Test]
    public function revenue_is_summed_per_currency(): void
    {
        $this->setUpAdminTestEnvironment();
        $invoiceFactory = Invoice::factory();
        $invoiceFactory->create(
            [
                'user_id' => $this->regularUser->id,
                'payment_amount' => '100.50',
                'payment_currency' => 'CZK',
            ],
        );
        $invoiceFactory->create(
            [
                'user_id' => $this->regularUser->id,
                'payment_amount' => '200.25',
                'payment_currency' => 'CZK',
            ],
        );
        $invoiceFactory->create(
            [
                'user_id' => $this->regularUser->id,
                'payment_amount' => '10.00',
                'payment_currency' => 'EUR',
            ],
        );
        $httpClient = $this->actingAs($this->adminUser, 'backpack');
        $httpResponse = $httpClient->get('/admin/dashboard');

        $httpResponse->assertViewHas(
            'dashboard',
            fn (AdminDashboardDTO $dashboard): bool => $this->sums($dashboard->statistics->revenue) === ['CZK 300.75', 'EUR 10'],
        );
    }

    #[Test]
    public function revenue_is_the_tax_base_of_issued_invoices_and_the_month_follows_the_tax_point(): void
    {
        // 23:30 UTC on 28 February is already 1 March in Prague
        $this->travelTo(
            CarbonImmutable::parse('2026-02-28 23:30', 'UTC'),
        );
        $now = CarbonImmutable::now();
        $this->setUpAdminTestEnvironment();
        $invoiceFactory = Invoice::factory();
        $invoiceFactory->create(
            [
                'user_id' => $this->regularUser->id,
                'tax_point_date' => '2026-03-01',
                'payment_amount' => '100.00',
            ],
        );
        $payerInvoice = $invoiceFactory->create(
            [
                'user_id' => $this->regularUser->id,
                'tax_point_date' => '2026-02-28',
                'issued_at' => $now->subDays(31),
                'is_vat_payer' => true,
                'payment_amount' => '121.00',
            ],
        );
        $vatLineQuery = VatLine::query();
        $vatLineQuery->create(
            [
                'invoice_id' => $payerInvoice->id,
                'rate' => 21,
                'base' => '100.00',
                'vat' => '21.00',
            ],
        );
        $draftFactory = $invoiceFactory->draft();
        $draftFactory->create(
            ['user_id' => $this->regularUser->id, 'payment_amount' => '5000'],
        );
        $httpClient = $this->actingAs($this->adminUser, 'backpack');
        $httpResponse = $httpClient->get('/admin/dashboard');

        $httpResponse->assertViewHas(
            'dashboard',
            fn (AdminDashboardDTO $dashboard): bool => $this->sums($dashboard->statistics->revenue) === ['CZK 200']
                && $this->sums($dashboard->statistics->monthlyRevenue) === ['CZK 100']
                && $dashboard->statistics->invoiceCount === 2
                && $dashboard->statistics->recentInvoiceCount === 1,
        );
    }

    #[Test]
    public function the_dashboard_opens_without_statistics_for_an_admin_without_the_permission(): void
    {
        $this->setUpAdminTestEnvironment();
        $httpClient = $this->actingAs($this->regularUser, 'backpack');
        $httpResponse = $httpClient->get('/admin/dashboard');

        $httpResponse = $httpResponse->assertOk();
        $httpResponse = $httpResponse->assertViewHas('dashboard', null);
        $httpResponse->assertDontSee(
            __('admin.dashboard.revenue_overview'),
        );
    }

    /**
     * @param  list<Money>  $revenue
     * @return list<string>
     */
    private function sums(array $revenue): array
    {
        return array_map(
            fn (Money $amount): string => $amount->currency->value . ' ' . $amount->amount,
            $revenue,
        );
    }
}
