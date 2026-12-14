<?php

declare(strict_types=1);

namespace Tests\Feature\Application\ReceivedDocument;

use App\Application\ReceivedDocument\Commands\CreateReceivedDocument;
use App\Application\ReceivedDocument\Commands\DeleteReceivedDocument;
use App\Application\ReceivedDocument\Commands\UpdateReceivedDocument;
use App\Application\Shared\UseCase\Actor;
use App\Application\Shared\UseCase\Contracts\AuthorizingUseCaseRunnerInterface;
use App\Domain\Party\DTO\DocumentPartyDTO;
use App\Domain\Party\Exceptions\ContactNotFoundException;
use App\Domain\Party\ValueObjects\BusinessId;
use App\Domain\Party\ValueObjects\ContactId;
use App\Domain\ReceivedDocument\DTO\ReceivedDocumentWriteData;
use App\Domain\ReceivedDocument\Exceptions\ReceivedDocumentCategoryArchivedException;
use App\Domain\ReceivedDocument\Exceptions\ReceivedDocumentCategoryNotFoundException;
use App\Domain\ReceivedDocument\Exceptions\ReceivedDocumentNotFoundException;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentCategoryId;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentId;
use App\Domain\Shared\Money\Enums\Currency;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\User\Enums\Permission;
use App\Models\Business;
use App\Models\Contact;
use App\Models\ReceivedDocument;
use App\Models\ReceivedDocumentCategory;
use App\Models\User;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsBackendUsers;
use Tests\Support\BuildsInvoiceInput;
use Tests\Support\BuildsParties;
use Tests\Support\RunsUseCases;
use Tests\TestCase;

/**
 * The contact rejection is reached only after the gate, so it also proves received document.create on the web guard.
 */
final class ReceivedDocumentUseCasesTest extends TestCase
{
    use BuildsBackendUsers;
    use BuildsInvoiceInput;
    use BuildsParties;
    use RunsUseCases;

    #[Test]
    public function creating_a_received_document_rejects_the_contact_of_another_user(): void
    {
        $user = $this->frontendUser();
        [$business] = $this->issuerOf($user);
        $userFactory = User::factory();
        $other = $userFactory->create();
        $contactFactory = Contact::factory();
        $contact = $contactFactory->create(['user_id' => $other->id]);
        $categoryFactory = ReceivedDocumentCategory::factory();
        $category = $categoryFactory->create(['user_id' => $user->id]);

        $this->expectException(ContactNotFoundException::class);

        $this->createReceivedDocument(
            $user,
            $this->writeData(
                $business,
                ContactId::fromInt($contact->id),
                $category->id,
            ),
        );
    }

    #[Test]
    public function creating_a_received_document_rejects_the_category_of_another_user(): void
    {
        $user = $this->frontendUser();
        [$business] = $this->issuerOf($user);
        $categoryFactory = ReceivedDocumentCategory::factory();
        $category = $categoryFactory->create();

        $this->expectException(ReceivedDocumentCategoryNotFoundException::class);

        $this->createReceivedDocument(
            $user,
            $this->writeData(
                $business,
                null,
                $category->id,
            ),
        );
    }

    #[Test]
    public function creating_a_received_document_rejects_an_archived_category(): void
    {
        $user = $this->frontendUser();
        [$business] = $this->issuerOf($user);
        $categoryFactory = ReceivedDocumentCategory::factory();
        $category = $categoryFactory->create(
            [
                'user_id' => $user->id,
                'archived_at' => CarbonImmutable::now(),
            ],
        );

        $this->expectException(ReceivedDocumentCategoryArchivedException::class);

        $this->createReceivedDocument(
            $user,
            $this->writeData(
                $business,
                null,
                $category->id,
            ),
        );
    }

    #[Test]
    public function updating_a_received_document_keeps_its_category_archived_meanwhile(): void
    {
        $user = $this->frontendUser();
        [$business] = $this->issuerOf($user);
        $receivedDocumentFactory = ReceivedDocument::factory();
        $receivedDocument = $receivedDocumentFactory->create(
            [
                'user_id' => $user->id,
                'business_id' => $business->id,
            ],
        );
        $categoryQuery = ReceivedDocumentCategory::query();
        $categoryQuery->whereKey($receivedDocument->category_id);
        $categoryQuery->update(['archived_at' => CarbonImmutable::now()]);

        $updated = $this->runAs(
            $this->idOf($user),
            new UpdateReceivedDocument(
                $this->idOf($user),
                ReceivedDocumentId::fromInt($receivedDocument->id),
                $this->writeData(
                    $business,
                    null,
                    $receivedDocument->category_id,
                ),
            ),
        );

        $this->assertSame($receivedDocument->category_id, $updated->categoryId?->value);
    }

    #[Test]
    public function deleting_another_owners_received_document_is_not_found_and_keeps_it(): void
    {
        $admin = $this->backendUser(Permission::RECEIVED_DOCUMENT_DELETE);
        $owner = $this->frontendUser();
        $receivedDocumentFactory = ReceivedDocument::factory();
        $receivedDocument = $receivedDocumentFactory->create();
        $useCases = $this->app->make(AuthorizingUseCaseRunnerInterface::class);

        try {
            $useCases->run(
                Actor::admin(
                    $this->idOf($admin),
                ),
                new DeleteReceivedDocument(
                    $this->idOf($owner),
                    ReceivedDocumentId::fromInt($receivedDocument->id),
                ),
            );
            $this->fail('The received document of another owner was deleted');
        } catch (ReceivedDocumentNotFoundException) {
            $this->assertModelExists($receivedDocument);
        }
    }

    private function createReceivedDocument(User $user, ReceivedDocumentWriteData $data): void
    {
        $this->runAs(
            $this->idOf($user),
            new CreateReceivedDocument(
                $this->idOf($user),
                $data,
            ),
        );
    }

    private function writeData(
        Business $business,
        ?ContactId $contactId,
        int $categoryId,
    ): ReceivedDocumentWriteData {
        return new ReceivedDocumentWriteData(
            BusinessId::fromInt($business->id),
            $contactId,
            null,
            new DocumentPartyDTO(
                'One-off supplier',
                null,
                null,
                $this->brnoAddress(),
                null,
                null,
            ),
            null,
            new DateTimeImmutable('2026-01-15'),
            Money::fromString('123.45', Currency::CZK),
            ReceivedDocumentCategoryId::fromInt($categoryId),
            null,
            null,
            null,
            Money::fromString('0.00', Currency::CZK),
            false,
            null,
        );
    }
}
