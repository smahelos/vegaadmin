<?php

declare(strict_types=1);

namespace App\Application\User\Commands;

use App\Application\ReceivedDocument\Commands\CreateDefaultReceivedDocumentCategories;
use App\Application\Shared\UseCase\Actor;
use App\Application\Shared\UseCase\Contracts\AuthorizingUseCaseRunnerInterface;
use App\Application\User\Support\PlanRoleAssignments;
use App\Domain\User\Contracts\UserWriteRepositoryInterface;
use App\Domain\User\DTO\UserDTO;
use App\Domain\User\ValueObjects\UserId;

final class CreateUserHandler
{
    public function __construct(
        private readonly UserWriteRepositoryInterface $users,
        private readonly PlanRoleAssignments $planRoles,
        private readonly AuthorizingUseCaseRunnerInterface $useCases,
    ) {}

    public function handle(CreateUser $command): UserDTO
    {
        $created = $this->users->newAccount($command->data);
        $userId = UserId::fromInt($created->id);
        $this->users->syncRolesAndPermissions(
            $userId,
            $command->roleIds,
            $command->permissionIds,
        );
        $this->planRoles->recordIfChanged($userId, []);
        // A frontend account holds a plan role; an admin account gets no categories (PRD_RECEIVED_DOCUMENTS section 5)
        if ($this->planRoles->planRoles($userId) !== []) {
            $this->useCases->run(
                Actor::user($userId),
                new CreateDefaultReceivedDocumentCategories($userId),
            );
        }

        return $created;
    }
}
