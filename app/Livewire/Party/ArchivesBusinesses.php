<?php

declare(strict_types=1);

namespace App\Livewire\Party;

use App\Application\Party\Commands\ArchiveBusiness;
use App\Application\Party\Commands\RestoreBusiness;
use App\Application\Party\Queries\ListActiveBusinesses;
use App\Domain\Party\Exceptions\BusinessArchivedException;
use App\Domain\Party\Exceptions\DefaultBusinessRequiredException;
use App\Domain\Party\ValueObjects\BusinessId;
use Livewire\Attributes\Locked;

/**
 * Archiving and restoring a business, shared by its detail and the list. Archiving the default business while others
 * stay active asks which of them becomes the default; the component's archive action then runs again.
 */
trait ArchivesBusinesses
{
    use ArchivesParties;

    /** The default business whose archiving waits for a new default. */
    #[Locked]
    public ?int $archivingDefault = null;

    public string $newDefault = '';

    public function cancelArchive(): void
    {
        $this->archivingDefault = null;
        $this->newDefault = '';
    }

    protected function archiveBusiness(BusinessId $id): void
    {
        $this->clearMessages();
        $newDefault = $this->newDefault === '' ? null : BusinessId::fromInt((int) $this->newDefault);

        try {
            $this->runUseCase(
                new ArchiveBusiness(
                    $this->userId(),
                    $id,
                    $newDefault,
                ),
            );
        } catch (DefaultBusinessRequiredException) {
            $this->archivingDefault = $id->value;

            return;
        } catch (BusinessArchivedException) {
            $this->errorMessage = __('businesses.messages.new_default_archived');

            return;
        }

        $this->cancelArchive();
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
     * The other active businesses by name, while a new default is being chosen.
     *
     * @return array<int, string>
     */
    protected function newDefaultOptions(): array
    {
        if ($this->archivingDefault === null) {
            return [];
        }

        $archived = BusinessId::fromInt($this->archivingDefault);
        $active = $this->runUseCase(
            new ListActiveBusinesses($this->userId()),
        );
        $options = [];
        foreach ($active as $other) {
            if (!$other->id->equals($archived)) {
                $options[$other->id->value] = $other->profile->name;
            }
        }

        return $options;
    }
}
