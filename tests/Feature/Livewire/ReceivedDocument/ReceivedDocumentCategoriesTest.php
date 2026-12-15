<?php

declare(strict_types=1);

namespace Tests\Feature\Livewire\ReceivedDocument;

use App\Domain\ReceivedDocument\Exceptions\ReceivedDocumentCategoryNotFoundException;
use App\Domain\User\Enums\Permission;
use App\Livewire\ReceivedDocument\ReceivedDocumentCategories;
use App\Models\ReceivedDocument;
use App\Models\ReceivedDocumentCategory;
use App\Models\ReceivedDocumentLine;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsParties;
use Tests\TestCase;

final class ReceivedDocumentCategoriesTest extends TestCase
{
    use BuildsParties;

    protected function setUp(): void
    {
        parent::setUp();
        URL::defaults(['locale' => 'cs']);
    }

    #[Test]
    public function a_guest_is_sent_to_the_login(): void
    {
        $httpResponse = $this->get(
            route('frontend.received-document-categories.index'),
        );

        $httpResponse->assertRedirect('/login');
    }

    #[Test]
    public function a_user_without_the_permission_is_forbidden(): void
    {
        $userFactory = User::factory();
        $this->actingAs($userFactory->create());

        $httpResponse = $this->get(
            route('frontend.received-document-categories.index'),
        );

        $httpResponse->assertForbidden();
    }

    #[Test]
    public function the_page_lists_only_the_users_categories(): void
    {
        $user = $this->frontendUser();
        $categoryFactory = ReceivedDocumentCategory::factory();
        $own = $categoryFactory->create(['user_id' => $user->id]);
        $foreign = $categoryFactory->create();
        $this->actingAs($user);

        $httpResponse = $this->get(
            route('frontend.received-document-categories.index'),
        );

        $httpResponse->assertOk();
        $httpResponse->assertSee($own->name);
        $httpResponse->assertDontSee($foreign->name);
    }

    #[Test]
    public function the_list_shows_ten_active_categories_a_page_and_the_archived_ones_behind_the_switch(): void
    {
        $user = $this->frontendUser();
        $categoryFactory = ReceivedDocumentCategory::factory();
        foreach (range(1, 11) as $number) {
            $categoryFactory->create(
                [
                    'user_id' => $user->id,
                    'name' => sprintf('Kategorie %02d', $number),
                ],
            );
        }
        $categoryFactory->create(
            [
                'user_id' => $user->id,
                'name' => 'Archivní',
                'archived_at' => CarbonImmutable::now(),
            ],
        );
        $this->actingAs($user);

        $component = Livewire::test(ReceivedDocumentCategories::class);
        $component->assertSee('Kategorie 10');
        $component->assertDontSee('Kategorie 11');
        $component->assertDontSee('Archivní');
        $component->call('nextPage');
        $component->assertSee('Kategorie 11');
        $component->call('showArchived', true);

        $component->assertSee('Archivní');
        $component->assertDontSee('Kategorie 01');
        $component->assertDontSee(
            __('received_documents.categories.actions.create'),
        );
    }

    #[Test]
    public function the_name_header_toggles_the_sort_direction(): void
    {
        $user = $this->frontendUser();
        $categoryFactory = ReceivedDocumentCategory::factory();
        $categoryFactory->create(['user_id' => $user->id, 'name' => 'Alpha']);
        $categoryFactory->create(['user_id' => $user->id, 'name' => 'Beta']);
        $this->actingAs($user);

        $component = Livewire::test(ReceivedDocumentCategories::class);
        $component->assertSeeInOrder(['Alpha', 'Beta']);
        $component->call('sortBy', 'name');

        $component->assertSeeInOrder(['Beta', 'Alpha']);
    }

    #[Test]
    public function a_user_adds_and_renames_a_category(): void
    {
        $user = $this->frontendUser();
        $this->actingAs($user);

        $component = Livewire::test(ReceivedDocumentCategories::class);
        $component->set('name', '  Školení  ');
        $component->call('create');
        $component->assertHasNoErrors();
        $categoryQuery = ReceivedDocumentCategory::where('user_id', $user->id);
        $category = $categoryQuery->sole();
        $component->call('edit', $category->id);
        $component->set('editName', 'Kurzy');
        $component->call('save');

        $component->assertHasNoErrors();
        $component->assertSee(
            __('received_documents.categories.messages.updated'),
        );
        $category->refresh();
        $this->assertSame('Kurzy', $category->name);
    }

    #[Test]
    public function the_name_of_an_archived_category_points_to_restoring_it(): void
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
        $this->actingAs($user);

        $component = Livewire::test(ReceivedDocumentCategories::class);
        $component->set('name', 'Školení');
        $component->call('create');

        $component->assertHasErrors(['name']);
        $component->assertSee(
            __(
                'received_documents.categories.validation.name_taken_archived',
            ),
        );
    }

    #[Test]
    public function removing_a_used_category_after_the_confirmation_archives_it(): void
    {
        $user = $this->frontendUser();
        $receivedDocumentFactory = ReceivedDocument::factory();
        $document = $receivedDocumentFactory->create(['user_id' => $user->id]);
        $categoryFactory = ReceivedDocumentCategory::factory();
        $category = $categoryFactory->create(['user_id' => $user->id]);
        ReceivedDocumentLine::create(
            [
                'document_id' => $document->id,
                'description' => 'Office supplies',
                'category_id' => $category->id,
                'amount' => $document->total,
            ],
        );
        $this->actingAs($user);

        $component = Livewire::test(ReceivedDocumentCategories::class);
        $component->call('confirmRemove', $category->id);
        $component->assertSee(
            __('received_documents.categories.titles.remove'),
        );
        $component->call('remove');

        $component->assertSee(
            __('received_documents.categories.messages.archived'),
        );
        $category->refresh();
        $this->assertNotNull($category->archived_at);
    }

    #[Test]
    public function removing_another_users_category_is_not_found(): void
    {
        $user = $this->frontendUser();
        $categoryFactory = ReceivedDocumentCategory::factory();
        $foreign = $categoryFactory->create();
        $this->actingAs($user);

        $component = Livewire::test(ReceivedDocumentCategories::class);
        $component->call('confirmRemove', $foreign->id);

        try {
            $component->call('remove');
            $this->fail('The category of another user was removed');
        } catch (ReceivedDocumentCategoryNotFoundException) {
            $this->assertModelExists($foreign);
        }
    }

    #[Test]
    public function a_user_who_only_views_categories_cannot_change_them(): void
    {
        $user = $this->frontendUser();
        $user->removeRole('frontend_user');
        $user->givePermissionTo(Permission::RECEIVED_DOCUMENT_CATEGORY_VIEW);
        $this->actingAs($user);

        $component = Livewire::test(ReceivedDocumentCategories::class);
        $component->assertDontSee(
            __('received_documents.categories.actions.create'),
        );
        $component->set('name', 'Školení');
        $component->call('create');

        $component->assertForbidden();
    }
}
