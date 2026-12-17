<?php

declare(strict_types=1);

namespace App\Application\Subscription\Commands;

use App\Application\Shared\UseCase\Access;
use App\Application\Shared\UseCase\Contracts\CommandInterface;
use App\Application\Shared\UseCase\OwnedUseCase;
use App\Domain\Subscription\DTO\SubscriptionDTO;
use App\Domain\Subscription\DTO\SubscriptionWriteData;
use App\Domain\Subscription\ValueObjects\SubscriptionId;
use App\Domain\User\Enums\Permission;
use App\Domain\User\ValueObjects\UserId;

/** @implements CommandInterface<SubscriptionDTO> */
final readonly class UpdateSubscription extends OwnedUseCase implements CommandInterface
{
    public function __construct(
        UserId $owner,
        public SubscriptionId $id,
        public SubscriptionWriteData $data,
    ) {
        parent::__construct($owner);
    }

    public static function access(): Access
    {
        return Access::permission(Permission::SUBSCRIPTION_UPDATE);
    }
}
