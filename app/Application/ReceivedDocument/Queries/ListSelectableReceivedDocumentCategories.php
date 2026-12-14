<?php

declare(strict_types=1);

namespace App\Application\ReceivedDocument\Queries;

use App\Application\Shared\UseCase\Access;
use App\Application\Shared\UseCase\Contracts\QueryInterface;
use App\Application\Shared\UseCase\OwnedUseCase;
use App\Domain\ReceivedDocument\DTO\ReceivedDocumentCategoryDTO;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentCategoryId;
use App\Domain\User\Enums\Permission;
use App\Domain\User\ValueObjects\UserId;

/**
 * The owner's active categories a received document can take, searched by the term, and the category a stored
 * document keeps even when it is archived.
 *
 * @implements QueryInterface<list<ReceivedDocumentCategoryDTO>>
 */
final readonly class ListSelectableReceivedDocumentCategories extends OwnedUseCase implements QueryInterface
{
    public function __construct(
        UserId $owner,
        public ?string $term,
        public ?ReceivedDocumentCategoryId $kept,
    ) {
        parent::__construct($owner);
    }

    public static function access(): Access
    {
        return Access::anyOf(
            Permission::RECEIVED_DOCUMENT_CREATE,
            Permission::RECEIVED_DOCUMENT_UPDATE,
        );
    }
}
