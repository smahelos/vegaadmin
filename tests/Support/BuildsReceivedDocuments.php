<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Application\Party\Queries\GetDocumentContact;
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
use App\Domain\ReceivedDocument\ValueObjects\ReceivedTaxDocument;
use App\Domain\Shared\File\DTO\IncomingFile;
use App\Domain\Shared\Money\Enums\Currency;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\Shared\Tax\ValueObjects\VatLine;
use App\Domain\User\ValueObjects\UserId;
use App\Models\Business;
use App\Models\ReceivedDocument;
use App\Models\ReceivedDocumentCategory;
use App\Models\User;
use DateTimeImmutable;
use Illuminate\Support\Facades\Storage;

/**
 * Received documents created through CreateReceivedDocument, as the owner; the host test uses BuildsInvoiceInput,
 * BuildsParties and RunsUseCases and fakes the `documents` and `public` disks.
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
        $supplier = new DocumentPartyDTO(
            'One-off supplier',
            null,
            null,
            $this->brnoAddress(),
            null,
            null,
        );
        if ($contactId !== null) {
            // The form stores the contact as it loads it
            $owner = UserId::fromInt($business->user_id);
            $contact = $this->runAs(
                $owner,
                new GetDocumentContact($owner, $contactId),
            );
            $supplier = DocumentPartyDTO::fromProfile($contact->profile);
        }

        return new ReceivedDocumentWriteData(
            BusinessId::fromInt($business->id),
            $contactId,
            $bankAccountId,
            $supplier,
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

    /** A received invoice of 1 210 CZK with one line at 21 % in a new category of the owner. */
    private function receivedInvoice(User $owner, string $rate = '21'): ReceivedInvoice
    {
        $base = Money::fromString('1000.00', Currency::CZK);

        return new ReceivedInvoice(
            ReceivedTaxDocument::withVat(
                'FV-2026-001',
                new DateTimeImmutable('2026-01-03'),
                new DateTimeImmutable('2026-01-01'),
                new DateTimeImmutable('2026-01-05'),
                [new VatLine(
                    $rate,
                    $base,
                    Money::fromString('210.00', Currency::CZK),
                )],
                [$this->receivedDocumentLine(
                    $this->categoryOf($owner),
                    $rate,
                    $base,
                )],
            ),
            new DateTimeImmutable('2026-01-17'),
        );
    }

    private function receivedDocumentWithFiles(): ReceivedDocument
    {
        $owner = $this->frontendUser();
        $created = $this->createReceivedDocument(
            $owner,
            $this->receivedDocumentData(
                $this->businessOf($owner),
                $this->otherExpense($owner),
                uploads: [$this->incomingFile(
                    'receipt.pdf',
                    'application/pdf',
                    '%PDF-1.4 receipt',
                )],
                supplierLogo: $this->incomingFile(
                    'supplier.png',
                    'image/png',
                    'supplier logo',
                ),
            ),
        );
        $receivedDocument = ReceivedDocument::findOrFail($created->id->value);
        $disk = Storage::disk('documents');
        $disk->assertExists($receivedDocument->attachments[0]);
        $disk = Storage::disk('public');
        $this->assertNotNull($receivedDocument->supplier_logo);
        $disk->assertExists($receivedDocument->supplier_logo);

        return $receivedDocument;
    }

    private function businessOf(User $owner): Business
    {
        [$business] = $this->issuerOf($owner);

        return $business;
    }
}
