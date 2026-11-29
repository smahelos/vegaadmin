<?php

declare(strict_types=1);

namespace App\Application\Analytics\Queries;

use App\Application\Analytics\Contracts\ApiStatisticsRepository;
use App\Domain\Shared\Authorization\ValueObjects\ReadScope;
use App\Domain\Shared\Time\Contracts\ClockInterface;

final class GetPaymentMethodsHandler
{
    public function __construct(
        private readonly ApiStatisticsRepository $statistics,
        private readonly ClockInterface $clock,
    ) {}

    /** @return list<array<string, mixed>> */
    public function handle(GetPaymentMethods $query, ReadScope $scope): array
    {
        $filter = $query->filter;

        return $this->statistics->paymentMethods(
            $scope,
            $filter->start($this->clock->today()),
            $filter->to,
            $filter->contactIds,
        );
    }
}
