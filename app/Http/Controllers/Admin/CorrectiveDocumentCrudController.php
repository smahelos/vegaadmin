<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Application\Invoice\Queries\GetIssuedCorrectiveDocumentPdf;
use App\Application\Shared\UseCase\Contracts\AuthorizingUseCaseRunnerInterface;
use App\Domain\Invoice\Enums\DocumentType;
use App\Domain\Invoice\ValueObjects\CorrectiveDocumentId;
use App\Domain\User\Enums\Permission;
use App\Infrastructure\Forms\User\OwnerFormFields;
use App\Models\IssuedDocument;
use App\Models\User;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\ShowOperation;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanel;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\HeaderUtils;

/**
 * Read-only, like invoices: the owner creates and issues corrective documents on the frontend (PRD issued
 * documents, section 7). The admin downloads the PDF stored at issue.
 *
 * @property-read CrudPanel $crud
 */
final class CorrectiveDocumentCrudController extends CrudController
{
    use GatesCrudOperations;
    use ListOperation;
    use NarrowsCrudTypes;
    use ShowOperation;

    public function __construct(
        private readonly AuthorizingUseCaseRunnerInterface $useCases,
    ) {
        parent::__construct();
    }

    public function setup(): void
    {
        CRUD::setModel(IssuedDocument::class);
        // A base clause, so the total entry count includes only this document type
        CRUD::addBaseClause(
            'where',
            'type',
            DocumentType::CORRECTIVE_DOCUMENT->value,
        );
        // The columns read the corrected invoice and the reason
        CRUD::addClause('with', 'correctiveDocument.invoice');
        CRUD::setRoute(
            config('backpack.base.route_prefix') . '/corrective-document',
        );
        CRUD::setEntityNameStrings(
            __('corrective_documents.entity.singular'),
            __('corrective_documents.entity.plural'),
        );
        $this->allowHeldOperations(
            [
                'list' => Permission::INVOICE_VIEW,
                'show' => Permission::INVOICE_VIEW,
            ],
        );
        CRUD::addButton(
            'line',
            'corrective_document_download',
            'view',
            'admin.buttons.corrective_document_download',
            'end',
        );
    }

    public function download(int $id): Response
    {
        // The route names the same use case in its `allowed` middleware: change them together
        $pdf = $this->useCases->run(
            $this->admin(),
            new GetIssuedCorrectiveDocumentPdf(
                CorrectiveDocumentId::fromInt($id),
            ),
        );
        $disposition = HeaderUtils::makeDisposition(
            HeaderUtils::DISPOSITION_ATTACHMENT,
            $pdf->filename,
        );

        return new Response(
            $pdf->content,
            200,
            ['Content-Type' => 'application/pdf', 'Content-Disposition' => $disposition],
        );
    }

    protected function setupListOperation(): void
    {
        CRUD::addFilter(
            OwnerFormFields::filter(
                __('corrective_documents.fields.user_id'),
            ),
            OwnerFormFields::names(),
        );
        $this->documentColumns();
    }

    protected function setupShowOperation(): void
    {
        $this->documentColumns();
        $column = CRUD::column('user_id');
        $column->type('select');
        $column->entity('user');
        $column->attribute('name');
        $column->model(User::class);
        $column->label(
            __('corrective_documents.fields.user_id'),
        );
        $column = CRUD::column('reason');
        $column->type('text');
        $column->label(
            __('corrective_documents.fields.reason'),
        );
        $column->value(
            fn (IssuedDocument $entry): string => $entry->correctiveDocument->reason ?? '',
        );
        $column = CRUD::column('currency');
        $column->label(
            __('corrective_documents.fields.currency'),
        );
        $column = CRUD::column('created_at');
        $column->type('datetime');
        $column->label(
            __('general.common.created_at'),
        );
    }

    private function documentColumns(): void
    {
        $column = CRUD::column('number');
        $column->label(
            __('corrective_documents.fields.number'),
        );
        $column->value(
            fn (IssuedDocument $entry): string => $entry->number ?? __('corrective_documents.titles.draft'),
        );
        $column = CRUD::column('invoice');
        $column->type('text');
        $column->label(
            __('corrective_documents.fields.invoice'),
        );
        $column->value(
            fn (IssuedDocument $entry): string => $entry->correctiveDocument->invoice->number ?? '',
        );
        $column->searchLogic(false);
        $column = CRUD::column('supplier_name');
        $column->type('text');
        $column->label(
            __('corrective_documents.fields.supplier'),
        );
        $column = CRUD::column('customer_name');
        $column->type('text');
        $column->label(
            __('corrective_documents.fields.customer'),
        );
        $column = CRUD::column('total');
        $column->type('number');
        $column->decimals(2);
        $column->label(
            __('corrective_documents.fields.difference'),
        );
        $column = CRUD::column('issue_date');
        $column->type('date');
        $column->label(
            __('corrective_documents.fields.issue_date'),
        );
        $column = CRUD::column('tax_point_date');
        $column->type('date');
        $column->label(
            __('corrective_documents.fields.correction_date'),
        );
    }
}
