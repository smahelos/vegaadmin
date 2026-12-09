<?php

declare(strict_types=1);

namespace App\Livewire\Party;

use App\Application\Party\Commands\RestoreBusiness;
use App\Application\Party\Commands\SetDefaultBusiness;
use App\Application\Party\Queries\FindDefaultBusiness;
use App\Application\Party\Queries\GetBusiness;
use App\Domain\Party\Exceptions\BusinessArchivedException;
use App\Domain\Party\ValueObjects\BusinessId;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The detail of one of the user's businesses with archiving, restoring and the default selection. Archiving the
 * default business while others stay active asks which of them becomes the default. The page has found the business
 * before mounting it.
 */
final class BusinessDetail extends Component
{
    use ArchivesBusinesses {
        askArchive as private askArchiveOf;
    }
    use ProvidesPartyOptions;

    #[Locked]
    public int $businessId;

    public function mount(int $businessId): void
    {
        $this->requireAllowed(GetBusiness::class);
        $this->businessId = $businessId;
    }

    /** The detail archives only the business it shows. */
    public function askArchive(): void
    {
        $this->askArchiveOf($this->businessId);
    }

    public function restore(): void
    {
        $this->requireAllowed(RestoreBusiness::class);
        $this->restoreBusiness($this->currentId());
    }

    public function makeDefault(): void
    {
        $this->requireAllowed(SetDefaultBusiness::class);
        $this->clearMessages();

        try {
            $this->runUseCase(
                new SetDefaultBusiness(
                    $this->userId(),
                    $this->currentId(),
                ),
            );
        } catch (BusinessArchivedException) {
            $this->errorMessage = __('businesses.messages.default_archived');

            return;
        }

        $this->successMessage = __('businesses.messages.default_changed');
    }

    public function render(): View
    {
        $owner = $this->userId();
        $business = $this->runUseCase(
            new GetBusiness($owner, $this->currentId()),
        );
        $defaultId = $this->runUseCase(
            new FindDefaultBusiness($owner),
        );

        return view(
            'livewire.party.business-detail',
            [
                'business' => $business,
                'isDefault' => $defaultId !== null && $defaultId->equals($business->id),
                'newDefaultOptions' => $this->newDefaultOptions($defaultId),
                'countries' => $this->countryOptions(),
                'languages' => $this->languageOptions(),
                'currencies' => $this->currencyOptions(),
            ],
        );
    }

    private function currentId(): BusinessId
    {
        return BusinessId::fromInt($this->businessId);
    }
}
