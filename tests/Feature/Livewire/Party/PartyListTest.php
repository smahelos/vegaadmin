<?php

declare(strict_types=1);

namespace Tests\Feature\Livewire\Party;

use App\Domain\Party\Exceptions\ContactNotFoundException;
use App\Domain\User\Enums\LimitedEntity;
use App\Domain\User\Enums\Permission;
use App\Livewire\Party\BusinessList;
use App\Livewire\Party\ContactList;
use App\Models\Business;
use App\Models\Contact;
use App\Models\User;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsParties;
use Tests\TestCase;

/**
 * BusinessList and ContactList share ListsParties and ArchivesParties: the contact list stands for both, the business
 * list adds the default mark and the choice of a new default.
 */
final class PartyListTest extends TestCase
{
    use BuildsParties;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        URL::defaults(['locale' => 'cs']);
        $this->user = $this->frontendUser();
        $this->actingAs($this->user);
    }

    #[Test]
    public function shows_only_the_users_active_contacts(): void
    {
        $contactFactory = Contact::factory();
        $contactFactory->create(['user_id' => $this->user->id, 'name' => 'Active Mine']);
        $archivedFactory = $contactFactory->archived();
        $archivedFactory->create(['user_id' => $this->user->id, 'name' => 'Archived Mine']);
        $contactFactory->create(['name' => 'Someone Else']);

        $component = Livewire::test(ContactList::class);
        $component->assertSee('Active Mine');
        $component->assertDontSee('Archived Mine');
        $component->assertDontSee('Someone Else');
    }

    #[Test]
    public function the_archive_tab_shows_archived_contacts(): void
    {
        $contactFactory = Contact::factory();
        $contactFactory->create(['user_id' => $this->user->id, 'name' => 'Active Mine']);
        $archivedFactory = $contactFactory->archived();
        $archivedFactory->create(['user_id' => $this->user->id, 'name' => 'Archived Mine']);

        $component = Livewire::test(ContactList::class);
        $component->call('showArchived', true);
        $component->assertSee('Archived Mine');
        $component->assertDontSee('Active Mine');
    }

    #[Test]
    public function searches_the_name_short_name_company_number_and_email(): void
    {
        $contactFactory = Contact::factory();
        $contactFactory->create(
            [
                'user_id' => $this->user->id,
                'name' => 'Nakladatelství',
                'short_name' => 'NAK',
            ],
        );
        $contactFactory->create(
            [
                'user_id' => $this->user->id,
                'name' => 'Tiskárna',
                'email' => 'tisk@example.test',
            ],
        );

        $component = Livewire::test(ContactList::class);
        $component->set('search', 'NAK');
        $component->assertSee('Nakladatelství');
        $component->assertDontSee('Tiskárna');
        $component->set('search', 'tisk@');
        $component->assertSee('Tiskárna');
        $component->assertDontSee('Nakladatelství');
    }

    #[Test]
    public function a_wildcard_in_the_search_is_taken_literally(): void
    {
        $contactFactory = Contact::factory();
        $contactFactory->create(['user_id' => $this->user->id, 'name' => 'Plain Name']);

        $component = Livewire::test(ContactList::class);
        $component->set('search', '%');
        $component->assertDontSee('Plain Name');
    }

    #[Test]
    public function the_business_list_marks_the_default_business(): void
    {
        $businessFactory = Business::factory();
        $business = $businessFactory->create(['user_id' => $this->user->id, 'name' => 'Default One']);
        $this->user->forceFill(['default_business_id' => $business->id]);
        $this->user->save();

        $component = Livewire::test(BusinessList::class);
        $component->assertSeeInOrder(
            ['Default One', __('businesses.fields.default')],
        );
    }

    #[Test]
    public function a_list_needs_the_view_permission(): void
    {
        $userFactory = User::factory();
        $this->actingAs($userFactory->create());

        $component = Livewire::test(ContactList::class);
        $component->assertForbidden();
        $component = Livewire::test(BusinessList::class);
        $component->assertForbidden();
    }

    #[Test]
    public function pagination_uses_the_shared_controls_and_resets_after_filtering(): void
    {
        $contactFactory = Contact::factory();
        for ($index = 1; $index <= 11; $index++) {
            $contactFactory->create(
                [
                    'user_id' => $this->user->id,
                    'name' => sprintf('Contact %02d', $index),
                ],
            );
        }

        $component = Livewire::test(ContactList::class);
        $component->assertSee('Contact 01');
        $component->assertDontSee('Contact 11');
        $component->assertSee(
            'aria-label="' . __('general.pagination.navigation') . '"',
            false,
        );
        $component->call('setPage', 2);
        $component->assertSee('Contact 11');
        $component->assertDontSee('Contact 01');
        $component->set('search', 'Contact 01');
        $component->assertSee('Contact 01');
        $component->assertViewHas(
            'contacts',
            fn ($contacts): bool => $contacts->currentPage() === 1 && $contacts->total() === 1,
        );
    }

    #[Test]
    public function archiving_a_row_moves_the_contact_to_the_archive_and_updates_the_usage(): void
    {
        $this->limitFrontendUser(LimitedEntity::CONTACT, 2);
        $contactFactory = Contact::factory();
        $contact = $contactFactory->create(['user_id' => $this->user->id, 'name' => 'Leaving Soon']);
        $contactFactory->create(['user_id' => $this->user->id]);

        $component = Livewire::test(ContactList::class);
        $component->assertSee('2 / 2');
        $component->assertSee(
            'aria-label="' . __('parties.actions.archive') . '"',
            false,
        );
        $component->call('askArchive', $contact->id);
        $component->assertSee(
            __('contacts.messages.confirm_archive'),
        );
        $this->assertNull($contact->fresh()?->archived_at);
        $component->call('archive');
        $component->assertDontSee(
            __('contacts.messages.confirm_archive'),
        );
        $component->assertSet(
            'successMessage',
            __('contacts.messages.archived'),
        );
        $component->assertSee('1 / 2');
        $component->assertDontSee('Leaving Soon');

        $this->assertNotNull($contact->fresh()?->archived_at);
    }

    #[Test]
    public function a_message_disappears_when_the_list_changes(): void
    {
        $contactFactory = Contact::factory();
        $contact = $contactFactory->create(['user_id' => $this->user->id]);
        $archivedFactory = $contactFactory->archived();
        $archived = $archivedFactory->create(['user_id' => $this->user->id]);

        $component = Livewire::test(ContactList::class);
        $component->call('askArchive', $contact->id);
        $component->call('archive');
        $component->call('showArchived', true);
        $component->assertSet('successMessage', null);

        $component->call('restore', $archived->id);
        $component->assertSet(
            'successMessage',
            __('contacts.messages.restored'),
        );
        $component->set('search', 'x');
        $component->assertSet('successMessage', null);
    }

    #[Test]
    public function cancelling_the_archive_dialog_keeps_the_contact(): void
    {
        $contactFactory = Contact::factory();
        $contact = $contactFactory->create(['user_id' => $this->user->id]);

        $component = Livewire::test(ContactList::class);
        $component->call('askArchive', $contact->id);
        $component->call('cancelArchive');
        $component->assertSet('archiving', null);
        $component->assertDontSee(
            __('contacts.messages.confirm_archive'),
        );
        $component->call('archive');

        $this->assertNull($contact->fresh()?->archived_at);
    }

    #[Test]
    public function restoring_a_row_brings_the_contact_back_within_the_limit(): void
    {
        $this->limitFrontendUser(LimitedEntity::CONTACT, 1);
        $contactFactory = Contact::factory();
        $archivedFactory = $contactFactory->archived();
        $contact = $archivedFactory->create(['user_id' => $this->user->id]);

        $component = Livewire::test(ContactList::class);
        $component->call('showArchived', true);
        $component->call('restore', $contact->id);
        $component->assertSet(
            'successMessage',
            __('contacts.messages.restored'),
        );

        $this->assertNull($contact->fresh()?->archived_at);
    }

    #[Test]
    public function restoring_a_row_over_the_limit_is_refused(): void
    {
        $this->limitFrontendUser(LimitedEntity::CONTACT, 1);
        $contactFactory = Contact::factory();
        $contactFactory->create(['user_id' => $this->user->id]);
        $archivedFactory = $contactFactory->archived();
        $contact = $archivedFactory->create(['user_id' => $this->user->id]);

        $component = Livewire::test(ContactList::class);
        $component->call('restore', $contact->id);
        $component->assertSet(
            'limitMessage',
            __('contacts.messages.limit_exceeded', ['limit' => 1]),
        );

        $this->assertNotNull($contact->fresh()?->archived_at);
    }

    #[Test]
    public function archiving_the_only_row_of_the_last_page_shows_the_previous_page(): void
    {
        $contactFactory = Contact::factory();
        $contactFactory = $contactFactory->count(11);
        $contactFactory->create(['user_id' => $this->user->id]);

        $component = Livewire::test(ContactList::class);
        $component->call('gotoPage', 2);
        $contacts = $component->viewData('contacts');
        $lastRow = $contacts->items()[0];
        $component->call('askArchive', $lastRow->id->value);
        $component->call('archive');

        $component->assertSet('paginators.page', 1);
        $contacts = $component->viewData('contacts');
        $this->assertCount(10, $contacts->items());
    }

    #[Test]
    public function archiving_the_default_business_from_its_row_asks_for_a_new_default(): void
    {
        $businessFactory = Business::factory();
        $default = $businessFactory->create(['user_id' => $this->user->id]);
        $other = $businessFactory->create(['user_id' => $this->user->id, 'name' => 'Next Default']);
        $this->user->forceFill(['default_business_id' => $default->id]);
        $this->user->save();

        $component = Livewire::test(BusinessList::class);
        $component->call('askArchive', $default->id);
        $component->assertSee(
            __('businesses.messages.choose_new_default'),
        );
        $component->call('archive');
        $component->assertHasErrors('newDefault');
        $this->assertNull($default->fresh()?->archived_at);

        $component->set('newDefault', (string) $other->id);
        $component->call('archive');
        $component->assertSet('archiving', null);
        $component->assertDontSee(
            __('businesses.messages.choose_new_default'),
        );

        $this->assertNotNull($default->fresh()?->archived_at);
        $this->assertSame($other->id, $this->user->fresh()?->default_business_id);
    }

    #[Test]
    public function row_actions_need_their_permissions(): void
    {
        $contactFactory = Contact::factory();
        $contact = $contactFactory->create(['user_id' => $this->user->id]);
        $this->user->removeRole('frontend_user');
        $this->user->givePermissionTo(Permission::CONTACT_VIEW);

        $component = Livewire::test(ContactList::class);
        $component->assertDontSee(
            'aria-label="' . __('parties.actions.archive') . '"',
            false,
        );
        $component->assertDontSee(
            'aria-label="' . __('general.actions.edit') . '"',
            false,
        );
        $component->call('askArchive', $contact->id);
        $component->assertForbidden();

        $this->assertNull($contact->fresh()?->archived_at);
    }

    #[Test]
    public function archiving_does_not_reach_the_contact_of_another_user(): void
    {
        $contactFactory = Contact::factory();
        $contact = $contactFactory->create();

        $component = Livewire::test(ContactList::class);

        try {
            $component->call('askArchive', $contact->id);
            $component->call('archive');
            $this->fail('Another user\'s contact was archived');
        } catch (ContactNotFoundException) {
            $this->assertNull($contact->fresh()?->archived_at);
        }
    }
}
