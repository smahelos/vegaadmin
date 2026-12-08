<?php

declare(strict_types=1);

namespace App\Application\Invoice\Services;

use App\Domain\Invoice\DTO\InvoiceProductDTO;
use App\Domain\Invoice\DTO\InvoiceProductWriteData;
use App\Domain\Invoice\Exceptions\InvoiceNotFoundException;
use App\Domain\Product\Contracts\CatalogProductReadRepositoryInterface;
use App\Domain\Product\Exceptions\ProductArchivedException;
use App\Domain\Shared\Authorization\ValueObjects\ReadScope;

/**
 * A draft line links only the owner's products; a product archived after the draft stored it stays, an archived one the
 * stored draft does not have is refused (D-050, point 20).
 */
final class InvoiceProductSelection
{
    public function __construct(private readonly CatalogProductReadRepositoryInterface $products) {}

    /**
     * @param  list<InvoiceProductWriteData>  $lines
     * @param  list<InvoiceProductDTO>  $stored  the lines of the stored draft, none for a new one
     *
     * @throws InvoiceNotFoundException
     * @throws ProductArchivedException
     */
    public function assertSelectable(
        ReadScope $scope,
        array $lines,
        array $stored,
    ): void {
        $storedIds = [];
        foreach ($stored as $line) {
            if ($line->productId !== null) {
                $storedIds[] = $line->productId->value;
            }
        }
        foreach ($lines as $line) {
            if ($line->productId === null) {
                continue;
            }
            if (!$this->products->isOwnedBy($line->productId, $scope)) {
                throw new InvoiceNotFoundException('Invoice product not accessible for user');
            }
            $picked = !in_array(
                $line->productId->value,
                $storedIds,
                true,
            );
            if ($picked && $this->products->isArchived($line->productId, $scope)) {
                throw new ProductArchivedException($line->productId);
            }
        }
    }
}
