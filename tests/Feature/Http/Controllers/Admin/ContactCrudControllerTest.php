<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Admin;

use App\Domain\User\Enums\LimitedEntity;
use App\Domain\User\Enums\Permission;
use App\Models\Contact;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\Support\BuildsBackendUsers;
use Tests\Support\BuildsParties;
use Tests\TestCase;

final class ContactCrudControllerTest extends TestCase
{
    use BuildsBackendUsers;
    use BuildsParties;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $userFactory = User::factory();
        $this->admin = $userFactory->create();
        $this->admin->assignRole(
            Role::findByName('admin', 'backpack'),
        );
    }

    #[Test]
    public function a_guest_is_sent_to_the_admin_login(): void
    {
        $httpResponse = $this->get('/admin/contact');
        $httpResponse->assertRedirect(
            route('backpack.auth.login'),
        );
    }

    #[Test]
    public function creates_a_contact_for_the_chosen_owner(): void
    {
        $owner = $this->frontendUser();

        $httpClient = $this->actingAs($this->admin, 'backpack');
        $httpResponse = $httpClient->post(
            '/admin/contact',
            [
                'user_id' => $owner->id,
                'name' => 'Admin Kontakt',
                'contact_person' => 'Eva',
                'is_vat_payer' => '1',
                'country' => 'CZ',
                '_save_action' => 'save_and_back',
            ],
        );
        $httpResponse->assertRedirect();

        $contactQuery = Contact::query();
        $contactQuery->where('user_id', $owner->id);
        $contact = $contactQuery->sole();
        $this->assertSame('Eva', $contact->contact_person);
        $this->assertTrue($contact->is_vat_payer);
    }

    #[Test]
    public function the_owners_capacity_limit_applies_in_the_admin(): void
    {
        $owner = $this->frontendUser();
        $this->limitFrontendUser(LimitedEntity::CONTACT, 0);

        $httpClient = $this->actingAs($this->admin, 'backpack');
        $httpResponse = $httpClient->post(
            '/admin/contact',
            [
                'user_id' => $owner->id,
                'name' => 'Nad limit',
                'is_vat_payer' => '0',
                'country' => 'CZ',
            ],
        );
        $httpResponse->assertRedirect();
        $httpResponse->assertSessionHasNoErrors();

        $contactQuery = Contact::query();
        $contactQuery->where('user_id', $owner->id);
        $this->assertSame(
            0,
            $contactQuery->count(),
        );
    }

    #[Test]
    public function the_preview_shows_the_vat_payer_flag(): void
    {
        $contactFactory = Contact::factory();
        $contact = $contactFactory->create(
            [
                'user_id' => $this->frontendUser()->id,
                'is_vat_payer' => true,
            ],
        );

        $httpClient = $this->actingAs($this->admin, 'backpack');
        $httpResponse = $httpClient->get('/admin/contact/' . $contact->id . '/show');
        $httpResponse->assertOk();
        $httpResponse->assertSeeText(
            __('contacts.fields.is_vat_payer'),
        );
    }

    #[Test]
    public function archives_and_restores_a_contact(): void
    {
        $contactFactory = Contact::factory();
        $contact = $contactFactory->create(['user_id' => $this->frontendUser()->id]);

        $httpClient = $this->actingAs($this->admin, 'backpack');
        $httpResponse = $httpClient->post(
            route('admin.contacts.archive', ['id' => $contact->id]),
        );
        $httpResponse->assertRedirect();
        $this->assertNotNull($contact->fresh()?->archived_at);

        $httpResponse = $this->post(
            route('admin.contacts.restore', ['id' => $contact->id]),
        );
        $httpResponse->assertRedirect();
        $this->assertNull($contact->fresh()?->archived_at);
    }

    #[Test]
    public function updating_needs_the_permission(): void
    {
        $contactFactory = Contact::factory();
        $contact = $contactFactory->create();
        $backendUser = $this->backendUser(Permission::CONTACT_VIEW);

        $httpClient = $this->actingAs($backendUser, 'backpack');
        $httpResponse = $httpClient->put('/admin/contact/' . $contact->id, [
            'id' => $contact->id,
            'name' => 'Změna',
        ]);
        $httpResponse->assertForbidden();
    }

    #[Test]
    public function a_missing_record_is_refused_without_the_permission_like_an_existing_one(): void
    {
        // A 404 here would tell a user without the permission which ids exist
        $contactQuery = Contact::query();
        $missingId = (int) $contactQuery->max('id') + 1;

        $httpClient = $this->actingAs(
            $this->backendUser(Permission::CONTACT_VIEW),
            'backpack',
        );
        foreach (['admin.contacts.archive', 'admin.contacts.restore'] as $routeName) {
            $httpResponse = $httpClient->post(
                route($routeName, ['id' => $missingId]),
            );
            $httpResponse->assertForbidden();
        }
    }

    #[Test]
    public function contact_upload_is_multipart_and_stores_a_source_logo(): void
    {
        Storage::fake('public');
        $this->actingAs($this->admin, 'backpack');
        $httpResponse = $this->get('/admin/contact/create');
        $httpResponse = $httpResponse->assertOk();
        $httpResponse->assertSee('enctype="multipart/form-data"', false);
        $userFactory = User::factory();
        $owner = $userFactory->create();
        $owner->assignRole(
            Role::findByName('frontend_user', 'web'),
        );
        $name = 'Contact with logo ' . uniqid();
        $fileFactory = UploadedFile::fake();
        $httpResponse = $this->post(
            '/admin/contact',
            [
                'user_id' => $owner->id,
                'name' => $name,
                'is_vat_payer' => '0',
                'logo' => $fileFactory->image('logo.png'),
            ],
        );
        $httpResponse = $httpResponse->assertSessionHasNoErrors();
        $httpResponse->assertRedirect();
        $contactQuery = Contact::where('name', $name);
        $contact = $contactQuery->sole();
        $this->assertNotNull($contact->logo);
        $disk = Storage::disk('public');
        $disk->assertExists($contact->logo);
        $httpResponse = $this->get('/admin/contact/' . $contact->id . '/edit');
        $httpResponse = $httpResponse->assertOk();
        $httpResponse->assertSee('enctype="multipart/form-data"', false);
        $first = $contact->logo;
        $httpResponse = $this->put(
            '/admin/contact/' . $contact->id,
            [
                'name' => $name,
                'is_vat_payer' => '0',
            ],
        );
        $httpResponse->assertSessionHasNoErrors();
        $this->assertSame($first, $contact->fresh()->logo);
        $httpResponse = $this->put(
            '/admin/contact/' . $contact->id,
            [
                'name' => $name,
                'is_vat_payer' => '0',
                'logo' => $fileFactory->image(
                    'replacement.png',
                    300,
                    120,
                ),
            ],
        );
        $httpResponse->assertSessionHasNoErrors();
        $second = $contact->fresh()->logo;
        $this->assertNotSame($first, $second);
        $disk->assertMissing($first);
        $disk->assertExists($second);
        $httpResponse = $this->put(
            '/admin/contact/' . $contact->id,
            [
                'name' => $name,
                'is_vat_payer' => '0',
                'remove_logo' => '1',
            ],
        );
        $httpResponse->assertSessionHasNoErrors();
        $this->assertNull($contact->fresh()->logo);
        $disk->assertMissing($second);
    }
}
