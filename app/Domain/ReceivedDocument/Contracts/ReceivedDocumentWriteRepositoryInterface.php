<?php

declare(strict_types=1);

namespace App\Domain\ReceivedDocument\Contracts;

use App\Domain\Party\DTO\DocumentParties;
use App\Domain\ReceivedDocument\DTO\ReceivedDocumentDTO;
use App\Domain\ReceivedDocument\DTO\ReceivedDocumentWriteData;
use App\Domain\ReceivedDocument\Exceptions\ReceivedDocumentDuplicateException;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentId;
use App\Domain\Shared\Authorization\ValueObjects\WriteScope;

interface ReceivedDocumentWriteRepositoryInterface
{
    /** Locks and rereads the received document in the surrounding transaction; null outside the scope. */
    public function findByIdForUpdate(ReceivedDocumentId $id, WriteScope $scope): ?ReceivedDocumentDTO;

    /**
     * @param  list<string>  $attachments
     *
     * @throws ReceivedDocumentDuplicateException
     */
    public function create(
        WriteScope $scope,
        ReceivedDocumentWriteData $data,
        DocumentParties $parties,
        array $attachments,
    ): ReceivedDocumentDTO;

    /**
     * Rewrites the document with its lines and VAT summary.
     *
     * @param  list<string>  $attachments
     *
     * @throws ReceivedDocumentDuplicateException
     */
    public function update(
        ReceivedDocumentId $id,
        WriteScope $scope,
        ReceivedDocumentWriteData $data,
        DocumentParties $parties,
        array $attachments,
    ): ReceivedDocumentDTO;

    public function delete(ReceivedDocumentId $id, WriteScope $scope): void;
}
