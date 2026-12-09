<?php

declare(strict_types=1);

namespace App\Livewire\Party;

use App\Application\Party\Commands\RestoreBusiness;
use App\Application\Party\Commands\RestoreContact;
use App\Domain\User\Exceptions\EntityLimitExceededException;
use App\Livewire\Shared\ActsForUser;
use App\Livewire\Shared\ThrottlesCreation;
use Closure;
use Livewire\Attributes\Locked;

/**
 * The archive dialog and the messages of archiving and restoring a business or contact, shared by their details and
 * lists. Restoring takes a place of the capacity limit, so it counts against the creation rate limit too.
 */
trait ArchivesParties
{
    use ActsForUser;
    use ThrottlesCreation;

    /** The record whose archiving waits in the dialog for the user's confirmation. */
    #[Locked]
    public ?int $archiving = null;

    public ?string $errorMessage = null;

    public ?string $limitMessage = null;

    public ?string $successMessage = null;

    /** A message belongs to the action that set it; the next request (a tab, search, page or sort) starts without. */
    public function hydrateArchivesParties(): void
    {
        $this->errorMessage = null;
        $this->limitMessage = null;
        $this->successMessage = null;
    }

    /**
     * @param  Closure(int): string  $limitExceeded  the message when the plan's limit refuses the restore
     */
    protected function restoreParty(
        RestoreBusiness|RestoreContact $restore,
        string $restored,
        Closure $limitExceeded,
    ): void {
        $this->errorMessage = $this->creationThrottled();
        if ($this->errorMessage !== null) {
            return;
        }

        try {
            $this->runUseCase($restore);
        } catch (EntityLimitExceededException $e) {
            $this->limitMessage = $limitExceeded($e->limit);

            return;
        }

        $this->successMessage = $restored;
    }
}
