<?php

declare(strict_types=1);

namespace App\Domain\ReceivedDocument\Exceptions;

use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentCategoryId;
use DomainException;

/**
 * The same answer for a missing category and another user's category.
 */
final class ReceivedDocumentCategoryNotFoundException extends DomainException
{
    public function __construct(ReceivedDocumentCategoryId $id)
    {
        parent::__construct("Received document category {$id->value} not found");
    }
}
