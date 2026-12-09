<?php

declare(strict_types=1);

namespace App\Livewire\Party;

use App\Application\Party\Commands\ArchiveBusiness;
use App\Application\Party\Commands\RestoreBusiness;
use App\Application\Party\Queries\ListActiveBusinesses;
use App\Domain\Party\Exceptions\BusinessArchivedException;
use App\Domain\Party\Exceptions\DefaultBusinessRequiredException;
use App\Domain\Party\ValueObjects\BusinessId;

/**
 * Archiving and restoring a business, shared by its detail and the list. The archive dialog of the default business
 * asks which of the other active businesses becomes the default.
 */
trait ArchivesBusinesses
{
    use ArchivesParties;

    public string $newDefault = '';

    public function askArchive(int $id): void
    {
        $this->requireAllowed(ArchiveBusiness::class);
        $this->clearMessages();
        $this->resetValidation();
        $this->newDefault = '';
        $this->archiving = $id;
    }

    public function cancelArchive(): void
    {
        $this->requireAllowed(ArchiveBusiness::class);
        $this->archiving = null;
    }

    public function archive(): void
    {
        $this->requireAllowed(ArchiveBusiness::class);
        if ($this->archiving === null) {
            return;
        }

        $newDefault = $this->newDefault === '' ? null : BusinessId::fromInt((int) $this->newDefault);

        try {
            $this->runUseCase(
                new ArchiveBusiness(
                    $this->userId(),
                    BusinessId::fromInt($this->archiving),
                    $newDefault,
                ),
            );
        } catch (DefaultBusinessRequiredException) {
            $this->addError(
                'newDefault',
                __('businesses.messages.default_required'),
            );

            return;
        } catch (BusinessArchivedException) {
            // The choice is no longer offered; the next confirmation starts from an empty one.
            $this->newDefault = '';
            $this->addError(
                'newDefault',
                __('businesses.messages.new_default_archived'),
            );

            return;
        }

        $this->archiving = null;
        $this->successMessage = __('businesses.messages.archived');
    }

    protected function restoreBusiness(BusinessId $id): void
    {
        $this->restoreParty(
            new RestoreBusiness($this->userId(), $id),
            __('businesses.messages.restored'),
            fn (int $limit): string => __('businesses.messages.limit_exceeded', ['limit' => $limit]),
        );
    }

    /**
     * The other active businesses by name, when the dialog archives the default business; empty otherwise.
     *
     * @return array<int, string>
     */
    protected function newDefaultOptions(?BusinessId $defaultId): array
    {
        if ($this->archiving === null || $defaultId === null || $defaultId->value !== $this->archiving) {
            return [];
        }

        $active = $this->runUseCase(
            new ListActiveBusinesses($this->userId()),
        );
        $options = [];
        foreach ($active as $other) {
            if (!$other->id->equals($defaultId)) {
                $options[$other->id->value] = $other->profile->name;
            }
        }

        return $options;
    }
}
