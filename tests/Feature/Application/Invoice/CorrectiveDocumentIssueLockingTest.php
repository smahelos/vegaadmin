<?php

declare(strict_types=1);

namespace Tests\Feature\Application\Invoice;

use App\Domain\Invoice\DTO\CorrectiveDocumentDTO;
use App\Domain\Invoice\Enums\DocumentType;
use App\Domain\Shared\Time\Contracts\ClockInterface;
use App\Models\Business;
use App\Models\User;
use Closure;
use DateTimeImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsIssuedInvoices;
use Tests\Support\BuildsParties;
use Tests\Support\RunsUseCases;
use Tests\TestCase;

/**
 * Issuing a corrective document locks its invoice before it reads the draft (D-050, point 14). A plain read of the
 * draft's lines before the lock would fix the transaction's snapshot, and a correction of the same invoice issued
 * while this one waited would stay unseen. The use cases run on their own connections with real transactions,
 * outside the RefreshDatabase transaction, whose earlier reads would fix the snapshot anyway.
 */
final class CorrectiveDocumentIssueLockingTest extends TestCase
{
    use BuildsIssuedInvoices;
    use BuildsParties;
    use RunsUseCases;

    private const CONNECTION = 'correction_race';

    private const COMPETITOR = 'correction_competitor';

    private const LOCK_WAIT_TIMEOUT = 1205;

    #[Test]
    public function a_correction_issued_meanwhile_waits_for_the_invoice_lock(): void
    {
        $default = config('database.default');
        $settings = config('database.connections.' . $default);
        config(
            [
                'database.connections.' . self::CONNECTION => $settings,
                'database.connections.' . self::COMPETITOR => $settings,
                'database.default' => self::CONNECTION,
            ],
        );
        try {
            $user = $this->frontendUser();
            $this->deleteAfterwards($user);
            $businessFactory = Business::factory();
            $business = $businessFactory->create(['user_id' => $user->id, 'is_vat_payer' => true]);
            $invoice = $this->issuedInvoiceOf(
                $user,
                $business,
                [[
                    'Konzultace',
                    '1',
                    '100',
                    '21',
                ]],
            );
            $first = $this->correctionDraftOf($user, $invoice);
            $second = $this->correctionDraftOf($user, $invoice);
            $competitorError = null;
            $this->beforeTheIssueDate(
                function () use ($user, $first, &$competitorError): void {
                    $competitorError = $this->competingIssue($user, $first);
                },
            );

            $this->issueCorrection(
                $user,
                $second,
                '20260003',
            );
        } finally {
            config(['database.default' => $default]);
        }

        $this->assertSame(self::LOCK_WAIT_TIMEOUT, $competitorError);
        $connection = DB::connection(self::CONNECTION);
        $documentQuery = $connection->table('issued_documents');
        $documentQuery->where('type', DocumentType::CORRECTIVE_DOCUMENT->value);
        $documentQuery->whereNotNull('issued_at');
        $issued = $documentQuery->pluck('id');
        $this->assertSame(
            [$second->id->value],
            $issued->all(),
        );
    }

    /**
     * Issues the other draft of the same invoice from a second connection while the issue under test is between
     * reading its draft and taking the issue date; the lock error code when it has to wait.
     */
    private function competingIssue(User $user, CorrectiveDocumentDTO $draft): ?int
    {
        $competitor = DB::connection(self::COMPETITOR);
        $competitor->statement('SET SESSION innodb_lock_wait_timeout = 1');
        config(['database.default' => self::COMPETITOR]);
        try {
            $this->issueCorrection(
                $user,
                $draft,
                '20260002',
            );

            return null;
        } catch (QueryException $e) {
            return $e->errorInfo[1] ?? null;
        } finally {
            config(['database.default' => self::CONNECTION]);
        }
    }

    /** Runs the callback once, the first time the issue asks for the time of issuing. */
    private function beforeTheIssueDate(Closure $callback): void
    {
        $clock = $this->app->make(ClockInterface::class);
        $this->app->instance(
            ClockInterface::class,
            new class($clock, $callback) implements ClockInterface
            {
                public function __construct(
                    private readonly ClockInterface $clock,
                    private ?Closure $callback,
                ) {}

                public function now(): DateTimeImmutable
                {
                    $callback = $this->callback;
                    $this->callback = null;
                    if ($callback !== null) {
                        $callback();
                    }

                    return $this->clock->now();
                }

                public function today(): DateTimeImmutable
                {
                    return $this->clock->today();
                }
            },
        );
    }

    /** The rows outlive the RefreshDatabase transaction, so the race connection deletes them after the test. */
    private function deleteAfterwards(User $user): void
    {
        $this->beforeApplicationDestroyed(
            function () use ($user): void {
                $connection = DB::connection(self::CONNECTION);
                $query = $connection->table('issued_documents');
                $query->where('user_id', $user->id);
                $query->where('type', DocumentType::CORRECTIVE_DOCUMENT->value);
                $query->delete();
                $query = $connection->table('issued_documents');
                $query->where('user_id', $user->id);
                $query->delete();
                $query = $connection->table('businesses');
                $query->where('user_id', $user->id);
                $query->delete();
                $query = $connection->table('model_has_roles');
                $query->where('model_type', User::class);
                $query->where('model_id', $user->id);
                $query->delete();
                $query = $connection->table('users');
                $query->where('id', $user->id);
                $query->delete();
            },
        );
    }
}
