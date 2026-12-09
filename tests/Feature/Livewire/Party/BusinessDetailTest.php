<?php

declare(strict_types=1);

namespace Tests\Feature\Livewire\Party;

use App\Domain\User\Enums\LimitedEntity;
use App\Domain\User\Enums\Permission;
use App\Livewire\Party\BusinessDetail;
use App\Models\Business;
use App\Models\User;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsParties;
use Tests\TestCase;

final class BusinessDetailTest extends TestCase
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
    public function archiving_the_default_business_asks_for_a_new_default_among_the_others(): void
    {
        $default = $this->business();
        $other = $this->business();
        $this->makeDefault($default);

        $detail = Livewire::test(BusinessDetail::class, ['businessId' => $default->id]);
        $detail->call('askArchive');
        $detail->assertSee(
            __('businesses.messages.choose_new_default'),
        );
        $detail->call('archive');
        $detail->assertHasErrors('newDefault');
        $this->assertNull($default->fresh()?->archived_at);

        $detail->set('newDefault', (string) $other->id);
        $detail->call('archive');
        $detail->assertSet('archiving', null);
        $this->assertNotNull($default->fresh()?->archived_at);
        $this->assertSame($other->id, $this->user->fresh()?->default_business_id);
    }

    #[Test]
    public function a_new_default_archived_meanwhile_is_reported_and_dropped(): void
    {
        $default = $this->business();
        $other = $this->business();
        $this->makeDefault($default);

        $detail = Livewire::test(BusinessDetail::class, ['businessId' => $default->id]);
        $detail->call('askArchive');
        $detail->call('archive');
        $detail->set('newDefault', (string) $other->id);
        $other->forceFill(['archived_at' => now()]);
        $other->save();
        $detail->call('archive');
        $detail->assertSee(
            __('businesses.messages.new_default_archived'),
        );
        $detail->assertDontSee(
            __('businesses.messages.default_required'),
        );
        $detail->assertSet('newDefault', '');
        $this->assertNull($default->fresh()?->archived_at);

        $detail->call('archive');
        $this->assertNotNull($default->fresh()?->archived_at);
        $this->assertNull($this->user->fresh()?->default_business_id);
    }

    #[Test]
    public function a_new_default_the_select_never_offers_asks_for_a_choice(): void
    {
        $default = $this->business();
        $this->business();
        $this->makeDefault($default);

        $detail = Livewire::test(BusinessDetail::class, ['businessId' => $default->id]);
        $detail->call('askArchive');
        $detail->set('newDefault', 'abc');
        $detail->call('archive');

        $detail->assertHasErrors('newDefault');
        $this->assertNull($default->fresh()?->archived_at);
    }

    #[Test]
    public function archives_the_shown_business_whatever_id_the_call_names(): void
    {
        $shown = $this->business();
        $other = $this->business();

        $component = Livewire::test(BusinessDetail::class, ['businessId' => $shown->id]);
        $component->call('askArchive', $other->id);
        $component->call('archive');

        $this->assertNotNull($shown->fresh()?->archived_at);
        $this->assertNull($other->fresh()?->archived_at);
    }

    #[Test]
    public function the_last_active_business_can_be_archived_and_leaves_no_default(): void
    {
        $only = $this->business();
        $this->makeDefault($only);

        $component = Livewire::test(BusinessDetail::class, ['businessId' => $only->id]);
        $component->call('askArchive');
        $component->assertDontSee(
            __('businesses.messages.choose_new_default'),
        );
        $component->call('archive');

        $this->assertNotNull($only->fresh()?->archived_at);
        $this->assertNull($this->user->fresh()?->default_business_id);
    }

    #[Test]
    public function a_business_restored_while_none_is_active_becomes_the_default(): void
    {
        $businessFactory = Business::factory();
        $archivedFactory = $businessFactory->archived();
        $archived = $archivedFactory->create(['user_id' => $this->user->id]);

        $component = Livewire::test(BusinessDetail::class, ['businessId' => $archived->id]);
        $component->call('restore');
        $component->assertSet(
            'successMessage',
            __('businesses.messages.restored'),
        );

        $this->assertNull($archived->fresh()?->archived_at);
        $this->assertSame($archived->id, $this->user->fresh()?->default_business_id);
    }

    #[Test]
    public function restoring_needs_a_free_place(): void
    {
        $this->limitFrontendUser(LimitedEntity::BUSINESS, 1);
        $this->business();
        $businessFactory = Business::factory();
        $archivedFactory = $businessFactory->archived();
        $archived = $archivedFactory->create(['user_id' => $this->user->id]);

        $component = Livewire::test(BusinessDetail::class, ['businessId' => $archived->id]);
        $component->call('restore');
        $component->assertSet(
            'limitMessage',
            __('businesses.messages.limit_exceeded', ['limit' => 1]),
        );

        $this->assertNotNull($archived->fresh()?->archived_at);
    }

    #[Test]
    public function makes_another_business_the_default(): void
    {
        $default = $this->business();
        $other = $this->business();
        $this->makeDefault($default);

        $component = Livewire::test(BusinessDetail::class, ['businessId' => $other->id]);
        $component->call('makeDefault');

        $this->assertSame($other->id, $this->user->fresh()?->default_business_id);
    }

    #[Test]
    public function archiving_needs_the_permission(): void
    {
        $business = $this->business();
        $this->user->removeRole('frontend_user');
        $this->user->givePermissionTo(Permission::BUSINESS_VIEW);

        $component = Livewire::test(BusinessDetail::class, ['businessId' => $business->id]);
        $component->call('askArchive');
        $component->assertForbidden();

        $this->assertNull($business->fresh()?->archived_at);
    }

    #[Test]
    public function shows_the_invoicing_settings(): void
    {
        $businessFactory = Business::factory();
        $business = $businessFactory->create(
            [
                'user_id' => $this->user->id,
                'is_vat_payer' => true,
                'register_entry' => 'C 1 vedená u Městského soudu v Praze',
                'document_language' => 'de',
                'currency' => 'CHF',
            ],
        );

        $component = Livewire::test(BusinessDetail::class, ['businessId' => $business->id]);
        $component->assertSee('C 1 vedená u Městského soudu v Praze');
        $component->assertSee('Němčina');
        $component->assertSee('CHF – švýcarský frank');
    }

    private function business(): Business
    {
        $businessFactory = Business::factory();

        return $businessFactory->create(['user_id' => $this->user->id]);
    }

    private function makeDefault(Business $business): void
    {
        $this->user->forceFill(['default_business_id' => $business->id]);
        $this->user->save();
    }
}
