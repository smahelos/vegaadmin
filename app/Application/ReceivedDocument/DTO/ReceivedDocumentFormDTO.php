<?php

declare(strict_types=1);

namespace App\Application\ReceivedDocument\DTO;

use App\Domain\ReceivedDocument\DTO\ReceivedDocumentDTO;

/**
 * What the form of a received document offers: the owner's active categories, the VAT rates and, when editing, the
 * stored document with the names of the categories its lines keep.
 */
final readonly class ReceivedDocumentFormDTO
{
    /**
     * @param  array<int, string>  $categories  the active categories by id, the ones a new line can take
     * @param  array<int, string>  $storedCategories  the categories the stored lines use by id, archived ones included
     * @param  list<string>  $taxRates  the VAT rates in percent without trailing zeros, highest first
     */
    public function __construct(
        public ?ReceivedDocumentDTO $document,
        public array $categories,
        public array $storedCategories,
        public array $taxRates,
    ) {}
}
