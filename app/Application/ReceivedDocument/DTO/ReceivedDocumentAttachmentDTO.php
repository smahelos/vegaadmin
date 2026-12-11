<?php

declare(strict_types=1);

namespace App\Application\ReceivedDocument\DTO;

final readonly class ReceivedDocumentAttachmentDTO
{
    public function __construct(
        public string $filename,
        public string $content,
    ) {}
}
