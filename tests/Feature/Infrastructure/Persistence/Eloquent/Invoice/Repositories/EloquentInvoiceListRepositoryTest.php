<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Persistence\Eloquent\Invoice\Repositories;

use App\Application\Invoice\Queries\ListInvoices;
use App\Domain\Invoice\DTO\InvoiceSearch;
use App\Domain\Shared\Pagination\DTO\PageRequest;
use App\Domain\User\ValueObjects\UserId;
use App\Models\IssuedDocument;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\RunsUseCases;
use Tests\TestCase;

final class EloquentInvoiceListRepositoryTest extends TestCase
{
    use RunsUseCases;

    /** @return array<string, array{string}> */
    public static function columnsOutsideTheAllowlist(): array
    {
        return [
            'existing column' => ['user_id'],
            'sql fragment' => ['id; drop table invoices'],
            'empty' => [''],
        ];
    }

    #[Test]
    public function sorts_by_an_allowed_column(): void
    {
        $this->assertSame(
            [
                '2026000003',
                '2026000001',
                '2026000002',
            ],
            $this->numbersSortedBy('customer_name'),
        );
    }

    #[Test]
    #[DataProvider('columnsOutsideTheAllowlist')]
    public function a_column_outside_the_allowlist_sorts_by_creation_time(string $sort): void
    {
        $this->assertSame(
            [
                '2026000002',
                '2026000003',
                '2026000001',
            ],
            $this->numbersSortedBy($sort),
        );
    }

    #[Test]
    public function lists_only_invoices(): void
    {
        $invoiceFactory = IssuedDocument::factory();
        $invoice = $invoiceFactory->create();
        $other = $invoiceFactory->create(['user_id' => $invoice->user_id]);
        // No other type exists yet, so the row gets one the enum does not know
        $query = DB::table('issued_documents');
        $query->where('id', $other->id);
        $query->update(
            [
                'type' => 'other',
                'payment_status' => null,
            ],
        );
        $owner = UserId::fromInt($invoice->user_id);
        $user = User::findOrFail($invoice->user_id);
        $user->assignRole('frontend_user');

        $result = $this->runAs(
            $owner,
            new ListInvoices(
                $owner,
                new InvoiceSearch(
                    '',
                    null,
                    null,
                    null,
                    'created_at',
                    true,
                ),
                new PageRequest,
            ),
        );

        $ids = [];
        foreach ($result->items() as $listed) {
            $ids[] = $listed->id->value;
        }
        $this->assertSame([$invoice->id], $ids);
    }

    /** @return list<string|null> */
    private function numbersSortedBy(string $sort): array
    {
        $userFactory = User::factory();
        $user = $userFactory->create();
        $user->assignRole('frontend_user');
        $invoiceFactory = IssuedDocument::factory();
        $rows = [
            [
                '2026000001',
                'Beta',
                '2026-03-01 00:00:00',
            ],
            [
                '2026000002',
                'Gamma',
                '2026-01-01 00:00:00',
            ],
            [
                '2026000003',
                'Alpha',
                '2026-02-01 00:00:00',
            ],
        ];
        foreach ($rows as [$number, $customer, $created]) {
            $invoiceFactory->create(
                [
                    'user_id' => $user->id,
                    'number' => $number,
                    'customer_name' => $customer,
                    'created_at' => $created,
                ],
            );
        }
        // The repository takes a scope only the gate issues, so the list is read through its use case
        $result = $this->runAs(
            UserId::fromInt($user->id),
            new ListInvoices(
                UserId::fromInt($user->id),
                new InvoiceSearch(
                    '',
                    null,
                    null,
                    null,
                    $sort,
                    true,
                ),
                new PageRequest,
            ),
        );
        $numbers = [];
        foreach ($result->items() as $invoice) {
            $numbers[] = $invoice->number;
        }

        return $numbers;
    }
}
