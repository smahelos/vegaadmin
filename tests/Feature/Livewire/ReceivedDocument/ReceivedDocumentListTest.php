<?php

declare(strict_types=1);

namespace Tests\Feature\Livewire\ReceivedDocument;

use App\Application\ReceivedDocument\Presenters\ReceivedDocumentPresenter;
use App\Domain\Shared\Money\Enums\Currency;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Livewire\ReceivedDocument\ReceivedDocumentList;
use App\Models\ReceivedDocument;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsInvoiceInput;
use Tests\Support\BuildsParties;
use Tests\Support\BuildsReceivedDocuments;
use Tests\Support\RunsUseCases;
use Tests\TestCase;

/** The owner's list of received documents (PRD_RECEIVED_DOCUMENTS section 6). */
final class ReceivedDocumentListTest extends TestCase
{
    use BuildsInvoiceInput;
    use BuildsParties;
    use BuildsReceivedDocuments;
    use RunsUseCases;

    protected function setUp(): void
    {
        parent::setUp();
        URL::defaults(['locale' => 'cs']);
        Storage::fake('documents');
        Storage::fake('public');
    }

    #[Test]
    public function a_guest_is_sent_to_the_login(): void
    {
        $httpResponse = $this->get(
            route('frontend.received-documents.index'),
        );

        $httpResponse->assertRedirect('/login');
    }

    #[Test]
    public function a_user_without_the_permission_is_forbidden(): void
    {
        $userFactory = User::factory();
        $this->actingAs($userFactory->create());

        $httpResponse = $this->get(
            route('frontend.received-documents.index'),
        );

        $httpResponse->assertForbidden();
    }

    #[Test]
    public function the_page_lists_only_the_owners_documents_with_their_total(): void
    {
        $owner = $this->frontendUser();
        $receivedDocumentFactory = ReceivedDocument::factory();
        $receivedDocumentFactory->create(
            [
                'user_id' => $owner->id,
                'supplier_name' => 'Own supplier',
                'total' => '1234.50',
            ],
        );
        $receivedDocumentFactory->create(['supplier_name' => 'Foreign supplier']);
        $presenter = $this->app->make(ReceivedDocumentPresenter::class);
        $this->actingAs($owner);

        $httpResponse = $this->get(
            route('frontend.received-documents.index'),
        );

        $httpResponse->assertOk();
        $httpResponse->assertSee('Own supplier');
        $httpResponse->assertSee(
            $presenter->amount(
                Money::fromString('1234.50', Currency::CZK),
                'cs',
            ),
        );
        $httpResponse->assertDontSee('Foreign supplier');
    }

    #[Test]
    public function the_list_is_newest_date_first_and_sorts_by_the_supplier(): void
    {
        $owner = $this->frontendUser();
        // The received invoice has the DUZP 2026-01-01 and the supplier "One-off supplier"
        $this->createReceivedDocument(
            $owner,
            $this->receivedDocumentData(
                $this->businessOf($owner),
                $this->receivedInvoice($owner),
            ),
        );
        $receivedDocumentFactory = ReceivedDocument::factory();
        $receivedDocumentFactory->create(
            [
                'user_id' => $owner->id,
                'supplier_name' => 'Charlie',
                'expense_date' => '2026-02-01',
            ],
        );
        $receivedDocumentFactory->create(
            [
                'user_id' => $owner->id,
                'supplier_name' => 'Alpha',
                'expense_date' => '2025-12-01',
            ],
        );
        $this->actingAs($owner);

        $component = Livewire::test(ReceivedDocumentList::class);

        $component->assertSeeInOrder([
            'Charlie',
            'One-off supplier',
            'Alpha',
        ]);
        $component->call('sortBy', 'supplier');
        $component->assertSeeInOrder([
            'Alpha',
            'Charlie',
            'One-off supplier',
        ]);
        $component->call('sortBy', 'supplier');
        $component->assertSeeInOrder([
            'One-off supplier',
            'Charlie',
            'Alpha',
        ]);
        // A sort key outside the allowlist falls back to the date
        $component->set('orderBy', 'total');
        $component->set('orderAsc', false);
        $component->assertSeeInOrder([
            'Charlie',
            'One-off supplier',
            'Alpha',
        ]);
    }

    #[Test]
    public function the_type_filter_keeps_the_documents_of_one_type(): void
    {
        $owner = $this->frontendUser();
        $this->createReceivedDocument(
            $owner,
            $this->receivedDocumentData(
                $this->businessOf($owner),
                $this->receivedInvoice($owner),
            ),
        );
        $receivedDocumentFactory = ReceivedDocument::factory();
        $receivedDocumentFactory->create(
            [
                'user_id' => $owner->id,
                'supplier_name' => 'Expense supplier',
            ],
        );
        $this->actingAs($owner);

        $component = Livewire::test(ReceivedDocumentList::class);
        $component->set('type', 'received_invoice');

        $component->assertSee('One-off supplier');
        $component->assertDontSee('Expense supplier');
        $component->set('type', 'unknown');
        $component->assertNotFound();
    }

    #[Test]
    public function the_list_shows_ten_documents_a_page(): void
    {
        $owner = $this->frontendUser();
        $receivedDocumentFactory = ReceivedDocument::factory(11);
        $receivedDocumentFactory->create(['user_id' => $owner->id]);
        $this->actingAs($owner);

        $component = Livewire::test(ReceivedDocumentList::class);

        $component->assertViewHas(
            'documents',
            fn (LengthAwarePaginator $documents): bool => $documents->count() === 10 && $documents->total() === 11,
        );
    }
}
