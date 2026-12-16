<?php

declare(strict_types=1);

namespace App\Domain\ReceivedDocument\DTO;

use App\Domain\ReceivedDocument\Enums\ReceivedDocumentSort;
use App\Domain\ReceivedDocument\Enums\ReceivedDocumentType;

/**
 * One page of the owner's received documents, of one type or of all.
 */
final readonly class ReceivedDocumentSearch
{
    public function __construct(
        public ?ReceivedDocumentType $type,
        public ReceivedDocumentSort $sort,
        public bool $ascending,
    ) {}
}
