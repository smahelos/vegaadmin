<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Application\ReceivedDocument\Commands\CreateReceivedDocument;
use App\Domain\Party\DTO\DocumentAccountDTO;
use App\Domain\Party\DTO\DocumentPartyDTO;
use App\Domain\Party\ValueObjects\BankAccountId;
use App\Domain\Party\ValueObjects\BusinessId;
use App\Domain\Party\ValueObjects\ContactId;
use App\Domain\ReceivedDocument\DTO\ReceivedDocumentDTO;
use App\Domain\ReceivedDocument\DTO\ReceivedDocumentWriteData;
use App\Domain\ReceivedDocument\ValueObjects\OtherExpense;
use App\Domain\ReceivedDocument\ValueObjects\Receipt;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentCategoryId;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentLine;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedInvoice;
use App\Domain\Shared\File\DTO\IncomingFile;
use App\Domain\Shared\Money\Enums\Currency;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Models\Business;
use App\Models\ReceivedDocumentCategory;
use App\Models\User;
use DateTimeImmutable;

/**
 * Received documents created through CreateReceivedDocument, as the owner; the host test uses BuildsParties and
 * RunsUseCases.
 */
trait BuildsReceivedDocuments
{
    /**
     * @param  list<IncomingFile>  $uploads
     */
    private function receivedDocumentData(
        Business $business,
        ReceivedInvoice|Receipt|OtherExpense $document,
        ?ContactId $contactId = null,
        ?BankAccountId $bankAccountId = null,
        ?DocumentAccountDTO $account = null,
        array $uploads = [],
        ?IncomingFile $supplierLogo = null,
    ): ReceivedDocumentWriteData {
        return new ReceivedDocumentWriteData(
            BusinessId::fromInt($business->id),
            $contactId,
            $bankAccountId,
            new DocumentPartyDTO(
                'One-off supplier',
                null,
                null,
                $this->brnoAddress(),
                null,
                null,
            ),
            $account,
            $document,
            'REF-' . uniqid(),
            null,
            $uploads,
            [],
            $supplierLogo,
        );
    }

    /** An other expense of 123.45 CZK with one line in a new category of the owner. */
    private function otherExpense(User $owner, string $total = '123.45'): OtherExpense
    {
        $amount = Money::fromString($total, Currency::CZK);

        return new OtherExpense(
            new DateTimeImmutable('2026-01-15'),
            $amount,
            [$this->receivedDocumentLine(
                $this->categoryOf($owner),
                null,
                $amount,
            )],
        );
    }

    private function receivedDocumentLine(
        ReceivedDocumentCategoryId $category,
        ?string $rate,
        Money $amount,
    ): ReceivedDocumentLine {
        return new ReceivedDocumentLine(
            'Office supplies',
            $category,
            false,
            $rate,
            $amount,
        );
    }

    private function categoryOf(User $owner): ReceivedDocumentCategoryId
    {
        $categoryFactory = ReceivedDocumentCategory::factory();
        $category = $categoryFactory->create(['user_id' => $owner->id]);

        return ReceivedDocumentCategoryId::fromInt($category->id);
    }

    private function createReceivedDocument(User $owner, ReceivedDocumentWriteData $data): ReceivedDocumentDTO
    {
        return $this->runAs(
            $this->idOf($owner),
            new CreateReceivedDocument(
                $this->idOf($owner),
                $data,
            ),
        );
    }

    /** A file on disk with the given content, as an upload reaches a Command. */
    private function incomingFile(
        string $name,
        string $mime,
        string $content,
    ): IncomingFile {
        $path = tempnam(sys_get_temp_dir(), 'billex-upload-');
        file_put_contents($path, $content);

        return new IncomingFile(
            originalName: $name,
            extension: pathinfo($name, PATHINFO_EXTENSION),
            mime: $mime,
            sizeBytes: strlen($content),
            path: $path,
        );
    }
}
