<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent\Invoice\Repositories;

use App\Domain\Invoice\Contracts\CorrectiveDocumentReadRepositoryInterface;
use App\Domain\Invoice\Contracts\CorrectiveDocumentWriteRepositoryInterface;
use App\Domain\Invoice\DTO\CorrectiveDocumentDTO;
use App\Domain\Invoice\DTO\CorrectiveDocumentWriteData;
use App\Domain\Invoice\DTO\CorrectiveLineWriteData;
use App\Domain\Invoice\DTO\InvoiceIssue;
use App\Domain\Invoice\Enums\DocumentType;
use App\Domain\Invoice\Exceptions\InvoiceNumberTakenException;
use App\Domain\Invoice\ValueObjects\CorrectiveDocumentId;
use App\Domain\Invoice\ValueObjects\InvoiceId;
use App\Domain\Invoice\ValueObjects\StoredPdf;
use App\Domain\Party\DTO\DocumentParties;
use App\Domain\Shared\Authorization\ValueObjects\AllOwnersScope;
use App\Domain\Shared\Authorization\ValueObjects\ReadScope;
use App\Domain\Shared\Authorization\ValueObjects\WriteScope;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\Shared\Tax\ValueObjects\VatLine;
use App\Infrastructure\Persistence\Eloquent\Invoice\Mappers\EloquentCorrectiveDocumentMapper;
use App\Infrastructure\Persistence\Eloquent\Invoice\Mappers\EloquentInvoiceMapper;
use App\Models\CorrectiveDocument;
use App\Models\CorrectiveDocumentLine;
use App\Models\IssuedDocument;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;

final class EloquentCorrectiveDocumentRepository implements CorrectiveDocumentReadRepositoryInterface, CorrectiveDocumentWriteRepositoryInterface
{
    public function __construct(
        private readonly EloquentCorrectiveDocumentMapper $mapper,
        private readonly EloquentInvoiceMapper $documentMapper,
    ) {}

    public function findById(CorrectiveDocumentId $id, ReadScope|AllOwnersScope $scope): ?CorrectiveDocumentDTO
    {
        $query = $this->correctiveDocuments();
        if ($scope instanceof ReadScope) {
            $query->where('user_id', $scope->owner->value);
        }
        $model = $query->find($id->value);

        return $model === null ? null : $this->mapper->toDto($model);
    }

    public function invoiceIdForUpdate(CorrectiveDocumentId $id, WriteScope $scope): ?InvoiceId
    {
        $query = CorrectiveDocument::query();
        $query->join(
            'issued_documents',
            'issued_documents.id',
            '=',
            'corrective_documents.document_id',
        );
        $query->where('corrective_documents.document_id', $id->value);
        $query->where('issued_documents.user_id', $scope->owner->value);
        $query->lockForUpdate();
        $invoiceId = $query->value('corrective_documents.invoice_id');

        return $invoiceId === null ? null : InvoiceId::fromInt((int) $invoiceId);
    }

    public function findByIdForUpdate(CorrectiveDocumentId $id, WriteScope $scope): ?CorrectiveDocumentDTO
    {
        $query = $this->correctiveDocuments();
        $query->whereKey($id->value);
        $query->where('user_id', $scope->owner->value);
        $query->lockForUpdate();
        $model = $query->first();

        return $model === null ? null : $this->mapper->toDto($model);
    }

    /** @return list<CorrectiveDocumentDTO> */
    public function listForInvoice(InvoiceId $invoiceId, ReadScope $scope): array
    {
        $query = $this->correctiveDocuments();
        $query->where('user_id', $scope->owner->value);
        $query->whereHas(
            'correctiveDocument',
            function (Builder $correction) use ($invoiceId): void {
                $correction->where('invoice_id', $invoiceId->value);
            },
        );
        $query->orderBy('id');

        $documents = [];
        foreach ($query->get() as $model) {
            $documents[] = $this->mapper->toDto($model);
        }

        return $documents;
    }

    /** @param  list<CorrectiveLineWriteData>  $lines */
    public function create(
        WriteScope $scope,
        CorrectiveDocumentWriteData $data,
        DocumentParties $parties,
        Money $total,
        array $lines,
    ): CorrectiveDocumentDTO {
        $attributes = $this->mapper->toAttributes(
            $data,
            $parties,
            $total,
        );
        $attributes['user_id'] = $scope->owner->value;
        $model = IssuedDocument::create($attributes);
        $correctionAttributes = $this->mapper->toCorrectionAttributes($data);
        $correctionAttributes['document_id'] = $model->id;
        CorrectiveDocument::create($correctionAttributes);
        $this->createLines($model, $lines);

        return $this->reloaded($model);
    }

    /** @param  list<CorrectiveLineWriteData>  $lines */
    public function update(
        CorrectiveDocumentId $id,
        WriteScope $scope,
        CorrectiveDocumentWriteData $data,
        DocumentParties $parties,
        Money $total,
        array $lines,
    ): CorrectiveDocumentDTO {
        $model = $this->owned($id, $scope);
        $model->update(
            $this->mapper->toAttributes(
                $data,
                $parties,
                $total,
            ),
        );
        $correctionQuery = CorrectiveDocument::query();
        $correctionQuery->whereKey($model->id);
        $correctionQuery->update(
            $this->mapper->toCorrectionAttributes($data),
        );
        // The rows of corrective_document_lines go with their lines (foreign key with cascade)
        $lineQuery = $model->lines();
        $lineQuery->delete();
        $this->createLines($model, $lines);

        return $this->reloaded($model);
    }

    /** @param  list<VatLine>  $vatLines */
    public function issue(
        CorrectiveDocumentId $id,
        WriteScope $scope,
        InvoiceIssue $issue,
        array $vatLines,
    ): CorrectiveDocumentDTO {
        $model = $this->owned($id, $scope);
        try {
            $model->update(
                $this->documentMapper->toIssueAttributes($issue),
            );
        } catch (UniqueConstraintViolationException $e) {
            throw new InvoiceNumberTakenException(previous: $e);
        }
        $relation = $model->vatLines();
        foreach ($vatLines as $vatLine) {
            $relation->create(
                $this->documentMapper->toVatLineAttributes($vatLine),
            );
        }

        return $this->reloaded($model);
    }

    public function storePdf(
        CorrectiveDocumentId $id,
        WriteScope $scope,
        StoredPdf $pdf,
    ): CorrectiveDocumentDTO {
        $model = $this->owned($id, $scope);
        $model->update(
            $this->documentMapper->toPdfAttributes($pdf),
        );

        return $this->reloaded($model);
    }

    public function delete(CorrectiveDocumentId $id, WriteScope $scope): void
    {
        // The type row, the lines and their references go with the document (foreign keys with cascade)
        $model = $this->owned($id, $scope);
        $model->delete();
    }

    /** @param  list<CorrectiveLineWriteData>  $lines */
    private function createLines(IssuedDocument $model, array $lines): void
    {
        $relation = $model->lines();
        foreach ($lines as $line) {
            $created = $relation->create(
                $this->documentMapper->toLineAttributes($line),
            );
            if ($line->correctedLineId !== null) {
                CorrectiveDocumentLine::create(
                    [
                        'line_id' => $created->id,
                        'document_id' => $model->id,
                        'corrected_line_id' => $line->correctedLineId->value,
                    ],
                );
            }
        }
    }

    private function owned(CorrectiveDocumentId $id, WriteScope $scope): IssuedDocument
    {
        $query = $this->correctiveDocuments();
        $query->where('user_id', $scope->owner->value);

        return $query->findOrFail($id->value);
    }

    private function reloaded(IssuedDocument $model): CorrectiveDocumentDTO
    {
        $model->load(EloquentCorrectiveDocumentMapper::RELATIONS);

        return $this->mapper->toDto($model);
    }

    /**
     * @return Builder<IssuedDocument>
     */
    private function correctiveDocuments(): Builder
    {
        $query = IssuedDocument::query();
        $query->where('type', DocumentType::CORRECTIVE_DOCUMENT->value);
        $query->with(EloquentCorrectiveDocumentMapper::RELATIONS);

        return $query;
    }
}
