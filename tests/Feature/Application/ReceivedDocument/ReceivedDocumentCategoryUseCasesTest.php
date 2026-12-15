<?php

declare(strict_types=1);

namespace Tests\Feature\Application\ReceivedDocument;

use App\Application\ReceivedDocument\Commands\CreateDefaultReceivedDocumentCategories;
use App\Application\ReceivedDocument\Commands\CreateReceivedDocumentCategory;
use App\Application\ReceivedDocument\Commands\RemoveReceivedDocumentCategory;
use App\Application\ReceivedDocument\Commands\RestoreReceivedDocumentCategory;
use App\Application\ReceivedDocument\Commands\UpdateReceivedDocumentCategory;
use App\Application\ReceivedDocument\Queries\ListReceivedDocumentCategories;
use App\Domain\ReceivedDocument\DTO\ReceivedDocumentCategoryDTO;
use App\Domain\ReceivedDocument\DTO\ReceivedDocumentCategoryWriteData;
use App\Domain\ReceivedDocument\Enums\ReceivedDocumentCategoryRemoval;
use App\Domain\ReceivedDocument\Exceptions\ReceivedDocumentCategoryNameTakenException;
use App\Domain\ReceivedDocument\Exceptions\ReceivedDocumentCategoryNotFoundException;
use App\Domain\ReceivedDocument\ValueObjects\OtherExpense;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentCategoryId;
use App\Domain\Shared\Money\Enums\Currency;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\Shared\Pagination\DTO\PageRequest;
use App\Models\ReceivedDocumentCategory;
use App\Models\User;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Support\Facades\App;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsInvoiceInput;
use Tests\Support\BuildsParties;
use Tests\Support\BuildsReceivedDocuments;
use Tests\Support\RunsUseCases;
use Tests\TestCase;

final class ReceivedDocumentCategoryUseCasesTest extends TestCase
{
    use BuildsInvoiceInput;
    use BuildsParties;
    use BuildsReceivedDocuments;
    use RunsUseCases;

    #[Test]
    public function a_user_adds_a_category(): void
    {
        $user = $this->frontendUser();

        $category = $this->create($user, 'Školení');

        $this->assertSame('Školení', $category->name);
        $this->assertDatabaseHas(
            'received_document_categories',
            [
                'id' => $category->id->value,
                'user_id' => $user->id,
                'archived_at' => null,
            ],
        );
    }

    #[Test]
    public function a_name_another_category_of_the_user_has_is_refused_whatever_its_case(): void
    {
        $user = $this->frontendUser();
        $this->create($user, 'Školení');

        try {
            $this->create($user, 'školení');
            $this->fail('A second category with the same name was created');
        } catch (ReceivedDocumentCategoryNameTakenException $e) {
            $this->assertFalse($e->archived);
        }
    }

    #[Test]
    public function the_name_of_an_archived_category_is_refused_as_archived(): void
    {
        $user = $this->frontendUser();
        $categoryFactory = ReceivedDocumentCategory::factory();
        $categoryFactory->create(
            [
                'user_id' => $user->id,
                'name' => 'Školení',
                'archived_at' => CarbonImmutable::now(),
            ],
        );

        try {
            $this->create($user, 'Školení');
            $this->fail('The name of an archived category was taken');
        } catch (ReceivedDocumentCategoryNameTakenException $e) {
            $this->assertTrue($e->archived);
        }
    }

    #[Test]
    public function another_user_may_have_a_category_of_the_same_name(): void
    {
        $this->create($this->frontendUser(), 'Školení');

        $category = $this->create($this->frontendUser(), 'Školení');

        $this->assertSame('Školení', $category->name);
    }

    #[Test]
    public function a_user_renames_a_category_and_may_keep_its_name(): void
    {
        $user = $this->frontendUser();
        $category = $this->create($user, 'Školení');

        $this->rename(
            $user,
            $category->id,
            'Školení',
        );
        $renamed = $this->rename(
            $user,
            $category->id,
            'Kurzy',
        );

        $this->assertSame('Kurzy', $renamed->name);
    }

    #[Test]
    public function renaming_another_users_category_is_not_found(): void
    {
        $user = $this->frontendUser();
        $categoryFactory = ReceivedDocumentCategory::factory();
        $foreign = $categoryFactory->create();

        $this->expectException(ReceivedDocumentCategoryNotFoundException::class);

        $this->rename(
            $user,
            ReceivedDocumentCategoryId::fromInt($foreign->id),
            'Kurzy',
        );
    }

    #[Test]
    public function removing_an_unused_category_deletes_it(): void
    {
        $user = $this->frontendUser();
        $category = $this->create($user, 'Školení');

        $removal = $this->remove($user, $category->id);

        $this->assertSame(ReceivedDocumentCategoryRemoval::DELETED, $removal);
        $this->assertDatabaseMissing(
            'received_document_categories',
            ['id' => $category->id->value],
        );
    }

    #[Test]
    public function removing_a_used_category_archives_it_and_restoring_brings_it_back(): void
    {
        $user = $this->frontendUser();
        [$business] = $this->issuerOf($user);
        $id = $this->create($user, 'Školení')->id;
        $amount = Money::fromString('100.00', Currency::CZK);
        $document = $this->createReceivedDocument(
            $user,
            $this->receivedDocumentData(
                $business,
                new OtherExpense(
                    new DateTimeImmutable('2026-01-15'),
                    $amount,
                    [$this->receivedDocumentLine(
                        $id,
                        null,
                        $amount,
                    )],
                ),
            ),
        );

        $removal = $this->remove($user, $id);
        $active = $this->categories($user);
        $archived = $this->categories($user, true);
        $this->runAs(
            $this->idOf($user),
            new RestoreReceivedDocumentCategory(
                $this->idOf($user),
                $id,
            ),
        );
        $restored = $this->categories($user);

        $this->assertSame(ReceivedDocumentCategoryRemoval::ARCHIVED, $removal);
        $this->assertSame([], $active);
        $this->assertTrue($archived[0]->isArchived());
        $this->assertFalse($restored[0]->isArchived());
        $this->assertDatabaseHas(
            'received_document_lines',
            [
                'document_id' => $document->id->value,
                'category_id' => $id->value,
            ],
        );
    }

    #[Test]
    public function removing_another_users_category_is_not_found_and_keeps_it(): void
    {
        $user = $this->frontendUser();
        $categoryFactory = ReceivedDocumentCategory::factory();
        $foreign = $categoryFactory->create();

        try {
            $this->remove(
                $user,
                ReceivedDocumentCategoryId::fromInt($foreign->id),
            );
            $this->fail('The category of another user was removed');
        } catch (ReceivedDocumentCategoryNotFoundException) {
            $this->assertModelExists($foreign);
        }
    }

    #[Test]
    public function the_list_holds_only_the_users_categories_by_name(): void
    {
        $user = $this->frontendUser();
        $categoryFactory = ReceivedDocumentCategory::factory();
        $categoryFactory->create();
        $this->create($user, 'Služby');
        $this->create($user, 'Materiál');

        $names = array_map(
            fn (ReceivedDocumentCategoryDTO $category): string => $category->name,
            $this->categories($user),
        );

        $this->assertSame(['Materiál', 'Služby'], $names);
    }

    #[Test]
    public function the_default_set_is_named_in_the_current_language_and_skips_names_the_user_has(): void
    {
        $user = $this->frontendUser();
        App::setLocale('de');
        $this->create($user, 'Marketing');

        $this->runAs(
            $this->idOf($user),
            new CreateDefaultReceivedDocumentCategories(
                $this->idOf($user),
            ),
        );

        $names = array_map(
            fn (ReceivedDocumentCategoryDTO $category): string => $category->name,
            $this->categories($user),
        );
        $this->assertCount(12, $names);
        $this->assertContains('Dienstleistungen', $names);
    }

    private function create(User $user, string $name): ReceivedDocumentCategoryDTO
    {
        return $this->runAs(
            $this->idOf($user),
            new CreateReceivedDocumentCategory(
                $this->idOf($user),
                new ReceivedDocumentCategoryWriteData($name),
            ),
        );
    }

    private function rename(
        User $user,
        ReceivedDocumentCategoryId $id,
        string $name,
    ): ReceivedDocumentCategoryDTO {
        return $this->runAs(
            $this->idOf($user),
            new UpdateReceivedDocumentCategory(
                $this->idOf($user),
                $id,
                new ReceivedDocumentCategoryWriteData($name),
            ),
        );
    }

    private function remove(User $user, ReceivedDocumentCategoryId $id): ReceivedDocumentCategoryRemoval
    {
        return $this->runAs(
            $this->idOf($user),
            new RemoveReceivedDocumentCategory(
                $this->idOf($user),
                $id,
            ),
        );
    }

    /** @return array<int, ReceivedDocumentCategoryDTO> */
    private function categories(User $user, bool $archived = false): array
    {
        $page = $this->runAs(
            $this->idOf($user),
            new ListReceivedDocumentCategories(
                $this->idOf($user),
                $archived,
                new PageRequest(1, 50),
                true,
            ),
        );

        return $page->items();
    }
}
