<?php

declare(strict_types=1);

namespace App\Domain\Invoice\Enums;

/**
 * Type of an issued document, stored in `issued_documents.type` (D-044).
 */
enum DocumentType: string
{
    case INVOICE = 'invoice';
    case CORRECTIVE_DOCUMENT = 'corrective_document';
}
