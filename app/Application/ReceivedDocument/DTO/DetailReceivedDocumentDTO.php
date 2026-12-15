<?php

declare(strict_types=1);

namespace App\Application\ReceivedDocument\DTO;

use App\Domain\ReceivedDocument\DTO\ReceivedDocumentDTO;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentLine;

/**
 * A received document with the names of the categories its lines use, for its detail page.
 */
final readonly class DetailReceivedDocumentDTO
{
    /** @param array<int, string> $categories name by category id */
    public function __construct(
        public ReceivedDocumentDTO $document,
        public array $categories,
    ) {}

    public function categoryName(ReceivedDocumentLine $line): string
    {
        return $this->categories[$line->categoryId->value] ?? '';
    }
}
