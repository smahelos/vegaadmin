<?php

declare(strict_types=1);

namespace App\Domain\ReceivedDocument\DTO;

use App\Domain\Party\DTO\DocumentParties;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentCategoryId;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentId;
use App\Domain\User\ValueObjects\UserId;

final readonly class ReceivedDocumentDTO
{
    /** @param list<string> $attachments */
    public function __construct(
        public ReceivedDocumentId $id,
        public UserId $userId,
        public ?ReceivedDocumentCategoryId $categoryId,
        public DocumentParties $parties,
        public array $attachments,
    ) {}
}
