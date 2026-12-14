<?php

declare(strict_types=1);

namespace App\Application\ReceivedDocument\Commands;

use App\Domain\ReceivedDocument\Contracts\ReceivedDocumentCategoryReadRepositoryInterface;
use App\Domain\ReceivedDocument\Contracts\ReceivedDocumentCategoryWriteRepositoryInterface;
use App\Domain\ReceivedDocument\DTO\ReceivedDocumentCategoryWriteData;
use App\Domain\Shared\Authorization\ValueObjects\WriteScope;
use App\Domain\Shared\Translation\Contracts\TranslatorInterface;
use App\Domain\User\Contracts\UserWriteRepositoryInterface;

/**
 * The names are stored as the user's own text: a later change of the language does not translate them. A name the
 * owner already has is skipped.
 */
final class CreateDefaultReceivedDocumentCategoriesHandler
{
    /** @var list<string> */
    private const NAMES = [
        'received_documents.categories.defaults.materials',
        'received_documents.categories.defaults.services',
        'received_documents.categories.defaults.rent_and_energy',
        'received_documents.categories.defaults.phone_and_internet',
        'received_documents.categories.defaults.software',
        'received_documents.categories.defaults.travel',
        'received_documents.categories.defaults.fuel',
        'received_documents.categories.defaults.marketing',
        'received_documents.categories.defaults.insurance',
        'received_documents.categories.defaults.fees',
        'received_documents.categories.defaults.office_supplies',
        'received_documents.categories.defaults.other',
    ];

    public function __construct(
        private readonly ReceivedDocumentCategoryReadRepositoryInterface $categories,
        private readonly ReceivedDocumentCategoryWriteRepositoryInterface $writer,
        private readonly TranslatorInterface $translator,
        private readonly UserWriteRepositoryInterface $users,
    ) {}

    public function handle(CreateDefaultReceivedDocumentCategories $command, WriteScope $scope): void
    {
        $this->users->lockForUpdate($command->owner);
        foreach (self::NAMES as $key) {
            $name = $this->translator->translate($key);
            if ($this->categories->findByName($name, $scope->read) !== null) {
                continue;
            }
            $this->writer->create(
                $scope,
                new ReceivedDocumentCategoryWriteData($name),
            );
        }
    }
}
