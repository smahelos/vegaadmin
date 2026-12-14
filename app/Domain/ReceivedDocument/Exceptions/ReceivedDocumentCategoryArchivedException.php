<?php

declare(strict_types=1);

namespace App\Domain\ReceivedDocument\Exceptions;

use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentCategoryId;
use DomainException;

/**
 * Thrown when a received document newly selects an archived category; a document keeps a category archived after
 * it was stored.
 */
final class ReceivedDocumentCategoryArchivedException extends DomainException
{
    public function __construct(ReceivedDocumentCategoryId $id)
    {
        parent::__construct("Received document category {$id->value} is archived");
    }
}
