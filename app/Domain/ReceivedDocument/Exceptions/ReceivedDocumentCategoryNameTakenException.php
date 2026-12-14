<?php

declare(strict_types=1);

namespace App\Domain\ReceivedDocument\Exceptions;

use DomainException;

/**
 * Another category of the owner has the name; when it is archived, the user restores it instead.
 */
final class ReceivedDocumentCategoryNameTakenException extends DomainException
{
    public function __construct(
        public readonly bool $archived,
    ) {
        parent::__construct(
            'Another received document category of the owner has the name',
        );
    }
}
