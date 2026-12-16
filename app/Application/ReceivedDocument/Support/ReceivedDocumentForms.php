<?php

declare(strict_types=1);

namespace App\Application\ReceivedDocument\Support;

use App\Application\ReceivedDocument\DTO\ReceivedDocumentFormDTO;
use App\Domain\ReceivedDocument\Contracts\ReceivedDocumentCategoryReadRepositoryInterface;
use App\Domain\ReceivedDocument\DTO\ReceivedDocumentDTO;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentCategoryId;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentLine;
use App\Domain\Shared\Authorization\ValueObjects\ReadScope;
use App\Domain\Shared\Tax\Contracts\TaxDtoReadRepositoryInterface;
use App\Domain\Shared\Tax\ValueObjects\VatLine;

final class ReceivedDocumentForms
{
    public function __construct(
        private readonly ReceivedDocumentCategoryReadRepositoryInterface $categories,
        private readonly TaxDtoReadRepositoryInterface $taxes,
    ) {}

    public function form(ReadScope $scope, ?ReceivedDocumentDTO $document): ReceivedDocumentFormDTO
    {
        $storedCategories = [];
        if ($document !== null) {
            $storedCategories = $this->categories->namesById(
                $scope,
                array_map(
                    fn (ReceivedDocumentLine $line): ReceivedDocumentCategoryId => $line->categoryId,
                    $document->lines(),
                ),
            );
        }

        return new ReceivedDocumentFormDTO(
            $document,
            $this->categories->activeNames($scope),
            $storedCategories,
            $this->taxRates($document),
        );
    }

    /**
     * The Czech rates of the VAT rate reference data (PRD_RECEIVED_DOCUMENTS 4.2), and on edit the rates of the stored
     * VAT summary, so a document keeps a rate the reference data no longer has.
     *
     * @return list<string>
     */
    private function taxRates(?ReceivedDocumentDTO $document): array
    {
        $rates = [];
        foreach ($this->taxes->getDphRatesForDropdown() as $rate) {
            $rates[] = VatLine::normalizedRate((string) $rate);
        }
        foreach ($document?->taxDocument()?->vatLines ?? [] as $vatLine) {
            $rates[] = $vatLine->rate;
        }
        $rates = array_values(
            array_unique($rates),
        );
        rsort($rates, SORT_NUMERIC);

        return $rates;
    }
}
