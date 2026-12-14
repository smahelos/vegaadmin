<?php

declare(strict_types=1);

namespace App\Domain\ReceivedDocument\Enums;

/**
 * What removing a category did: a category no document uses is deleted, a used one is archived (PRD section 5).
 */
enum ReceivedDocumentCategoryRemoval: string
{
    case DELETED = 'deleted';
    case ARCHIVED = 'archived';
}
