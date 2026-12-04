<?php

declare(strict_types=1);

namespace Tests\Feature\Models;

use App\Models\Business;
use App\Models\Contact;
use App\Models\IssuedDocument;
use App\Models\User;
use App\Models\UserActivitySummary;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class UserActivitySummaryFeatureTest extends TestCase
{
    #[Test]
    public function the_summary_counts_businesses_and_contacts_including_the_archive_and_one_off_invoices(): void
    {
        $userFactory = User::factory();
        $user = $userFactory->create();
        $businessFactory = Business::factory();
        $business = $businessFactory->create(['user_id' => $user->id]);
        $archivedBusinessFactory = $businessFactory->archived();
        $archivedBusinessFactory->create(['user_id' => $user->id]);
        $contactFactory = Contact::factory();
        $contactFactory->create(['user_id' => $user->id]);
        $archivedContactFactory = $contactFactory->archived();
        $archivedContactFactory->create(['user_id' => $user->id]);
        $invoiceFactory = IssuedDocument::factory();
        $invoiceFactory->create(['user_id' => $user->id, 'business_id' => $business->id]);
        $contactFactory->create();
        $businessFactory->create();
        $userActivitySummaryQuery = UserActivitySummary::where('user_id', $user->id);
        $summary = $userActivitySummaryQuery->sole();

        $this->assertSame($user->id, $summary->user->id);
        $this->assertSame(2, $summary->total_contacts);
        $this->assertSame(2, $summary->total_businesses);
        $this->assertSame(1, $summary->total_invoices);
        // Two businesses and two contacts repeat the invoice four times in the join
        $this->assertSame(1, $summary->invoices_last_30_days);
        $this->assertSame(1, $summary->invoices_last_7_days);
    }

    #[Test]
    public function the_summary_counts_only_issued_invoices_by_when_they_were_issued(): void
    {
        $now = CarbonImmutable::now();
        $userFactory = User::factory();
        $user = $userFactory->create();
        $invoiceFactory = IssuedDocument::factory();
        $invoiceFactory->create(
            [
                'user_id' => $user->id,
                'created_at' => $now,
                'issued_at' => $now->subDays(10),
            ],
        );
        $draftFactory = $invoiceFactory->draft();
        $draftFactory->create(['user_id' => $user->id, 'created_at' => $now]);
        $userActivitySummaryQuery = UserActivitySummary::where('user_id', $user->id);
        $summary = $userActivitySummaryQuery->sole();

        $this->assertSame(1, $summary->total_invoices);
        $this->assertSame(1, $summary->invoices_last_30_days);
        $this->assertSame(0, $summary->invoices_last_7_days);
        $lastInvoiceDate = $now->subDays(10);
        $this->assertSame(
            $lastInvoiceDate->format('Y-m-d H:i:s'),
            $summary->last_invoice_date->format('Y-m-d H:i:s'),
        );
    }
}
