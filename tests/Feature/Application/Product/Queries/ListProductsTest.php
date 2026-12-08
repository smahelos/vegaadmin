<?php

declare(strict_types=1);

namespace Tests\Feature\Application\Product\Queries;

use App\Application\Product\Queries\ListProducts;
use App\Application\Shared\UseCase\Actor;
use App\Application\Shared\UseCase\Contracts\AuthorizingUseCaseRunnerInterface;
use App\Domain\Invoice\Enums\DocumentType;
use App\Domain\Product\DTO\ProductDTO;
use App\Domain\Product\DTO\ProductSearch;
use App\Domain\Product\Enums\ProductSort;
use App\Domain\Product\ValueObjects\ProductId;
use App\Domain\Shared\Money\Enums\Currency;
use App\Domain\Shared\Pagination\DTO\PageRequest;
use App\Models\CorrectiveDocument;
use App\Models\IssuedDocument;
use App\Models\IssuedDocumentLine;
use App\Models\Product;
use App\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsParties;
use Tests\TestCase;

final class ListProductsTest extends TestCase
{
    use BuildsParties;

    #[Test]
    public function the_list_holds_only_the_users_products(): void
    {
        $owner = $this->frontendUser();
        $other = $this->frontendUser();
        $own = $this->productOf($owner, ['name' => 'Mine']);
        $this->productOf($other, ['name' => 'Theirs']);

        $names = $this->names($owner, $this->search());

        $this->assertSame([$own->name], $names);
    }

    #[Test]
    public function the_term_matches_the_name_or_the_description(): void
    {
        $owner = $this->frontendUser();
        $this->productOf($owner, ['name' => 'Garden hose']);
        $this->productOf($owner, ['name' => 'Rake', 'description' => 'For the garden']);
        $this->productOf($owner, ['name' => 'Hammer', 'description' => 'Tools']);

        $names = $this->names(
            $owner,
            $this->search(term: 'garden'),
        );

        $this->assertSame(['Garden hose', 'Rake'], $names);
    }

    #[Test]
    public function the_list_shows_active_or_archived_products(): void
    {
        $owner = $this->frontendUser();
        $this->productOf($owner, ['name' => 'Active']);
        $this->productOf(
            $owner,
            ['name' => 'Archived', 'archived_at' => '2026-12-01 10:00:00'],
        );

        $this->assertSame(
            ['Active'],
            $this->names($owner, $this->search()),
        );
        $this->assertSame(
            ['Archived'],
            $this->names(
                $owner,
                $this->search(archived: true),
            ),
        );
    }

    #[Test]
    public function the_currency_and_the_exclusion_leave_products_out(): void
    {
        $owner = $this->frontendUser();
        $this->productOf($owner, ['name' => 'Crowns', 'currency' => 'CZK']);
        $picked = $this->productOf($owner, ['name' => 'Picked', 'currency' => 'CZK']);
        $this->productOf($owner, ['name' => 'Euros', 'currency' => 'EUR']);

        $names = $this->names(
            $owner,
            $this->search(
                excluded: [ProductId::fromInt($picked->id)],
                currency: Currency::CZK,
            ),
        );

        $this->assertSame(['Crowns'], $names);
    }

    #[Test]
    public function the_list_sorts_by_the_number_of_invoices(): void
    {
        $owner = $this->frontendUser();
        $unused = $this->productOf($owner, ['name' => 'Unused']);
        $used = $this->productOf($owner, ['name' => 'Used']);
        $invoiceProductFactory = IssuedDocumentLine::factory();
        $invoiceProductFactory->create(['product_id' => $used->id]);

        $names = $this->names(
            $owner,
            $this->search(sort: ProductSort::INVOICES, ascending: false),
        );

        $this->assertSame([$used->name, $unused->name], $names);
    }

    #[Test]
    public function the_invoices_column_counts_each_invoice_once_and_no_corrective_documents(): void
    {
        $owner = $this->frontendUser();
        $repeated = $this->productOf($owner, ['name' => 'Four times on one invoice']);
        $corrected = $this->productOf($owner, ['name' => 'On two invoices and corrected']);
        $documentFactory = IssuedDocument::factory();
        $first = $documentFactory->create(['user_id' => $owner->id]);
        $second = $documentFactory->create(['user_id' => $owner->id]);
        $correction = $documentFactory->create(
            [
                'user_id' => $owner->id,
                'type' => DocumentType::CORRECTIVE_DOCUMENT->value,
                'payment_status' => null,
            ],
        );
        CorrectiveDocument::create(
            [
                'document_id' => $correction->id,
                'invoice_id' => $second->id,
                'reason' => 'Vrácení',
            ],
        );
        $lineFactory = IssuedDocumentLine::factory();
        foreach (
            [
                // Four lines of one invoice: counting lines would sort this product first
                [$repeated, $first],
                [$repeated, $first],
                [$repeated, $first],
                [$repeated, $first],
                [$corrected, $first],
                [$corrected, $second],
                [$corrected, $correction],
            ] as [$product, $document]
        ) {
            $lineFactory->create(
                ['product_id' => $product->id, 'document_id' => $document->id],
            );
        }

        $counts = [];
        foreach (
            $this->products(
                $owner,
                $this->search(sort: ProductSort::INVOICES, ascending: false),
            ) as $product
        ) {
            $counts[(string) $product->name] = count($product->invoices);
        }

        $this->assertSame(
            ['On two invoices and corrected' => 2, 'Four times on one invoice' => 1],
            $counts,
        );
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function productOf(User $owner, array $attributes): Product
    {
        $productFactory = Product::factory();

        return $productFactory->create(['user_id' => $owner->id] + $attributes);
    }

    /**
     * @param  list<ProductId>  $excluded
     */
    private function search(
        ?string $term = null,
        bool $archived = false,
        ProductSort $sort = ProductSort::NAME,
        bool $ascending = true,
        array $excluded = [],
        ?Currency $currency = null,
    ): ProductSearch {
        return new ProductSearch(
            $term,
            $archived,
            $sort,
            $ascending,
            $excluded,
            $currency,
        );
    }

    /**
     * @return list<string|null>
     */
    private function names(User $owner, ProductSearch $search): array
    {
        return array_map(
            fn (ProductDTO $product): ?string => $product->name,
            $this->products($owner, $search),
        );
    }

    /**
     * @return list<ProductDTO>
     */
    private function products(User $owner, ProductSearch $search): array
    {
        $useCases = app(AuthorizingUseCaseRunnerInterface::class);
        $page = $useCases->run(
            Actor::user(
                $this->idOf($owner),
            ),
            new ListProducts(
                $this->idOf($owner),
                $search,
                new PageRequest(1, 10),
            ),
        );

        return $page->items();
    }
}
