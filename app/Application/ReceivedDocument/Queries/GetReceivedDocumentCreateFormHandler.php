<?php

declare(strict_types=1);

namespace App\Application\ReceivedDocument\Queries;

use App\Application\ReceivedDocument\DTO\ReceivedDocumentFormDTO;
use App\Application\ReceivedDocument\Support\ReceivedDocumentForms;
use App\Domain\Shared\Authorization\ValueObjects\ReadScope;

final class GetReceivedDocumentCreateFormHandler
{
    public function __construct(private readonly ReceivedDocumentForms $forms) {}

    public function handle(GetReceivedDocumentCreateForm $query, ReadScope $scope): ReceivedDocumentFormDTO
    {
        return $this->forms->form($scope, null);
    }
}
