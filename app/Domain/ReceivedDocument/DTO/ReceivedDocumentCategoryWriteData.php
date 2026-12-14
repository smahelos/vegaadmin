<?php

declare(strict_types=1);

namespace App\Domain\ReceivedDocument\DTO;

final readonly class ReceivedDocumentCategoryWriteData
{
    public function __construct(
        public string $name,
    ) {}
}
