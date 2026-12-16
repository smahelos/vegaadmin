<?php

declare(strict_types=1);

namespace Tests\Feature\Livewire\ReceivedDocument;

use App\Application\ReceivedDocument\Presenters\ReceivedDocumentPresenter;
use App\Domain\Party\DTO\DocumentParties;
use App\Domain\ReceivedDocument\Contracts\ReceivedDocumentWriteRepositoryInterface;
use App\Domain\ReceivedDocument\DTO\ReceivedDocumentDTO;
use App\Domain\ReceivedDocument\DTO\ReceivedDocumentWriteData;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentId;
use App\Domain\Shared\Authorization\ValueObjects\WriteScope;
use App\Domain\User\Enums\Permission;
use App\Infrastructure\Persistence\Eloquent\ReceivedDocument\Repositories\EloquentReceivedDocumentRepository;
use App\Livewire\ReceivedDocument\ReceivedDocumentDetail;
use App\Models\ReceivedDocument;
use App\Models\ReceivedDocumentCategory;
use App\Models\User;
use DateTimeImmutable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Support\BuildsInvoiceInput;
use Tests\Support\BuildsParties;
use Tests\Support\BuildsReceivedDocuments;
use Tests\Support\RunsUseCases;
use Tests\TestCase;

/** The detail of a received document and deleting it (PRD_RECEIVED_DOCUMENTS section 6, A13). */
final class ReceivedDocumentDetailTest extends TestCase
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
        $receivedDocumentFactory = ReceivedDocument::factory();
        $receivedDocument = $receivedDocumentFactory->create();

        $httpResponse = $this->get(
            $this->url($receivedDocument),
        );

        $httpResponse->assertRedirect('/login');
    }

    #[Test]
    public function a_user_without_the_permission_is_forbidden(): void
    {
        $userFactory = User::factory();
        $user = $userFactory->create();
        $receivedDocumentFactory = ReceivedDocument::factory();
        $receivedDocument = $receivedDocumentFactory->create(['user_id' => $user->id]);
        $this->actingAs($user);

        $httpResponse = $this->get(
            $this->url($receivedDocument),
        );

        $httpResponse->assertForbidden();
    }

    #[Test]
    public function another_users_document_is_not_found(): void
    {
        $receivedDocumentFactory = ReceivedDocument::factory();
        $receivedDocument = $receivedDocumentFactory->create();
        $this->actingAs($this->frontendUser());

        $httpResponse = $this->get(
            $this->url($receivedDocument),
        );

        $httpResponse->assertNotFound();
    }

    #[Test]
    public function a_received_invoice_shows_its_dates_vat_summary_lines_with_categories_and_attachments(): void
    {
        $owner = $this->frontendUser();
        $created = $this->createReceivedDocument(
            $owner,
            $this->receivedDocumentData(
                $this->businessOf($owner),
                $this->receivedInvoice($owner),
                uploads: [$this->incomingFile(
                    'receipt.pdf',
                    'application/pdf',
                    '%PDF-1.4 receipt',
                )],
            ),
        );
        $categoryQuery = ReceivedDocumentCategory::where('user_id', $owner->id);
        $presenter = $this->app->make(ReceivedDocumentPresenter::class);
        $attachmentUrl = route(
            'frontend.received-documents.attachments.download',
            [
                'document' => $created->id->value,
                'attachment' => basename($created->attachments[0]),
            ],
        );
        $this->actingAs($owner);

        $httpResponse = $this->get(
            route('frontend.received-documents.show', ['document' => $created->id->value]),
        );

        $httpResponse->assertOk();
        $httpResponse->assertSeeInOrder(
            [
                __('received_documents.types.received_invoice'),
                'One-off supplier',
                'FV-2026-001',
                $presenter->date(
                    new DateTimeImmutable('2026-01-03'),
                    'cs',
                ),
                $presenter->date(
                    new DateTimeImmutable('2026-01-01'),
                    'cs',
                ),
                $presenter->date(
                    new DateTimeImmutable('2026-01-05'),
                    'cs',
                ),
                $presenter->date(
                    new DateTimeImmutable('2026-01-17'),
                    'cs',
                ),
                __('received_documents.fields.vat_lines'),
                '21 %',
                __('received_documents.fields.lines'),
                'Office supplies',
                $categoryQuery->value('name'),
            ],
            false,
        );
        $httpResponse->assertSee($attachmentUrl, false);
    }

    #[Test]
    public function an_other_expense_shows_its_expense_date_without_vat(): void
    {
        $owner = $this->frontendUser();
        $created = $this->createReceivedDocument(
            $owner,
            $this->receivedDocumentData(
                $this->businessOf($owner),
                $this->otherExpense($owner),
            ),
        );
        $presenter = $this->app->make(ReceivedDocumentPresenter::class);
        $this->actingAs($owner);

        $component = Livewire::test(
            ReceivedDocumentDetail::class,
            ['documentId' => $created->id->value],
        );

        $component->assertSee(
            __('received_documents.fields.payee'),
        );
        $component->assertSee(
            __('received_documents.fields.expense_date'),
        );
        $component->assertSee(
            $presenter->date(
                new DateTimeImmutable('2026-01-15'),
                'cs',
            ),
        );
        $component->assertDontSee(
            __('received_documents.fields.vat_lines'),
        );
        $component->assertDontSee(
            __('received_documents.fields.tax_point_date'),
        );
    }

    #[Test]
    public function deleting_after_the_retention_warning_removes_the_row_its_attachments_and_the_supplier_logo_copy(): void
    {
        $receivedDocument = $this->receivedDocumentWithFiles();
        $attachment = $receivedDocument->attachments[0];
        $logo = $receivedDocument->supplier_logo;
        $this->actingAs(
            User::findOrFail($receivedDocument->user_id),
        );

        $component = Livewire::test(
            ReceivedDocumentDetail::class,
            ['documentId' => $receivedDocument->id],
        );
        $component->call('askDelete');
        $component->assertSee(
            __('received_documents.messages.confirm_delete'),
        );
        $component->call('delete');

        $component->assertRedirect(
            route('frontend.received-documents.index'),
        );
        $this->assertSame(
            __('received_documents.messages.deleted'),
            session('success'),
        );
        $this->assertModelMissing($receivedDocument);
        $disk = Storage::disk('documents');
        $disk->assertMissing($attachment);
        $disk = Storage::disk('public');
        $disk->assertMissing($logo);
    }

    #[Test]
    public function deleting_without_the_confirmation_keeps_the_document(): void
    {
        $receivedDocument = $this->receivedDocumentWithFiles();
        $this->actingAs(
            User::findOrFail($receivedDocument->user_id),
        );

        $component = Livewire::test(
            ReceivedDocumentDetail::class,
            ['documentId' => $receivedDocument->id],
        );
        $component->call('askDelete');
        $component->call('cancelDelete');
        $component->call('delete');

        $component->assertNoRedirect();
        $this->assertModelExists($receivedDocument);
    }

    #[Test]
    public function a_user_without_the_delete_permission_cannot_delete(): void
    {
        $userFactory = User::factory();
        $user = $userFactory->create();
        $user->givePermissionTo(Permission::RECEIVED_DOCUMENT_VIEW);
        $receivedDocumentFactory = ReceivedDocument::factory();
        $receivedDocument = $receivedDocumentFactory->create(['user_id' => $user->id]);
        $this->actingAs($user);

        $component = Livewire::test(
            ReceivedDocumentDetail::class,
            ['documentId' => $receivedDocument->id],
        );
        $component->assertDontSee(
            __('general.actions.delete'),
        );
        $component->call('askDelete');

        $component->assertForbidden();
        $this->assertModelExists($receivedDocument);
    }

    #[Test]
    public function deleting_keeps_the_same_file_of_another_received_document(): void
    {
        $receivedDocument = $this->receivedDocumentWithFiles();
        $copy = $this->receivedDocumentWithFiles();
        $this->assertNotSame($receivedDocument->attachments, $copy->attachments);
        $this->actingAs(
            User::findOrFail($receivedDocument->user_id),
        );

        $component = Livewire::test(
            ReceivedDocumentDetail::class,
            ['documentId' => $receivedDocument->id],
        );
        $component->call('askDelete');
        $component->call('delete');

        $disk = Storage::disk('documents');
        $disk->assertExists($copy->attachments[0]);
    }

    #[Test]
    public function a_failed_delete_keeps_the_row_and_its_files(): void
    {
        $receivedDocument = $this->receivedDocumentWithFiles();
        $this->app->instance(
            ReceivedDocumentWriteRepositoryInterface::class,
            new class(new EloquentReceivedDocumentRepository) implements ReceivedDocumentWriteRepositoryInterface
            {
                public function __construct(
                    private readonly ReceivedDocumentWriteRepositoryInterface $repository,
                ) {}

                public function findByIdForUpdate(ReceivedDocumentId $id, WriteScope $scope): ?ReceivedDocumentDTO
                {
                    return $this->repository->findByIdForUpdate($id, $scope);
                }

                public function create(
                    WriteScope $scope,
                    ReceivedDocumentWriteData $data,
                    DocumentParties $parties,
                    array $attachments,
                ): ReceivedDocumentDTO {
                    return $this->repository->create(
                        $scope,
                        $data,
                        $parties,
                        $attachments,
                    );
                }

                public function update(
                    ReceivedDocumentId $id,
                    WriteScope $scope,
                    ReceivedDocumentWriteData $data,
                    DocumentParties $parties,
                    array $attachments,
                ): ReceivedDocumentDTO {
                    return $this->repository->update(
                        $id,
                        $scope,
                        $data,
                        $parties,
                        $attachments,
                    );
                }

                public function delete(ReceivedDocumentId $id, WriteScope $scope): void
                {
                    throw new RuntimeException('Persistence failed');
                }
            },
        );
        $this->actingAs(
            User::findOrFail($receivedDocument->user_id),
        );
        $component = Livewire::test(
            ReceivedDocumentDetail::class,
            ['documentId' => $receivedDocument->id],
        );
        $component->call('askDelete');

        try {
            $component->call('delete');
            $this->fail('The received document delete did not fail');
        } catch (RuntimeException $exception) {
            $this->assertSame('Persistence failed', $exception->getMessage());
        }

        $this->assertModelExists($receivedDocument);
        $disk = Storage::disk('documents');
        $disk->assertExists($receivedDocument->attachments[0]);
        $disk = Storage::disk('public');
        $disk->assertExists($receivedDocument->supplier_logo);
    }

    private function url(ReceivedDocument $receivedDocument): string
    {
        return route(
            'frontend.received-documents.show',
            ['document' => $receivedDocument->id],
        );
    }
}
