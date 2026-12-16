<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Application\ReceivedDocument\Presenters\ReceivedDocumentPresenter;
use App\Application\ReceivedDocument\Queries\GetAnyReceivedDocumentAttachment;
use App\Application\Shared\UseCase\Contracts\AuthorizingUseCaseRunnerInterface;
use App\Domain\ReceivedDocument\Enums\ReceivedDocumentType;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentId;
use App\Domain\Shared\Money\Enums\Currency;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\User\Enums\Permission;
use App\Http\Support\AttachmentDownload;
use App\Infrastructure\Forms\User\OwnerFormFields;
use App\Models\ReceivedDocument;
use App\Models\ReceivedDocumentLine;
use App\Models\ReceivedVatLine;
use App\Models\User;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\ShowOperation;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanel;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\App;

/**
 * Received documents read-only (D-051, point 9): the owner enters and deletes them in the frontend.
 *
 * @property-read CrudPanel $crud
 */
final class ReceivedDocumentCrudController extends CrudController
{
    use GatesCrudOperations;
    use ListOperation;
    use NarrowsCrudTypes;
    use ShowOperation;

    public function __construct(
        private readonly AuthorizingUseCaseRunnerInterface $useCases,
        private readonly ReceivedDocumentPresenter $presenter,
    ) {
        parent::__construct();
    }

    public function setup(): void
    {
        CRUD::setModel(ReceivedDocument::class);
        CRUD::setRoute(
            config('backpack.base.route_prefix') . '/received-document',
        );
        CRUD::setEntityNameStrings(
            __('received_documents.entity.singular'),
            __('received_documents.entity.plural'),
        );

        $this->allowHeldOperations(
            [
                'list' => Permission::RECEIVED_DOCUMENT_VIEW,
                'show' => Permission::RECEIVED_DOCUMENT_VIEW,
            ],
        );
    }

    public function downloadAttachment(int $id, string $attachment): Response
    {
        // The route names the same use case in its `allowed` middleware: change them together
        $file = $this->useCases->run(
            $this->admin(),
            new GetAnyReceivedDocumentAttachment(
                ReceivedDocumentId::fromInt($id),
                $attachment,
            ),
        );

        return AttachmentDownload::response($file);
    }

    protected function setupListOperation(): void
    {
        CRUD::addFilter(
            OwnerFormFields::filter(
                __('received_documents.fields.user_id'),
            ),
            OwnerFormFields::names(),
        );
        CRUD::addFilter(
            [
                'name' => 'type',
                'type' => 'select2',
                'label' => __('received_documents.fields.type'),
            ],
            self::typeLabels(),
        );

        $this->typeColumn();
        $column = CRUD::column('number');
        $column->label(
            __('received_documents.fields.number'),
        );
        $column = CRUD::column('supplier_name');
        $column->type('text');
        $column->label(
            __('received_documents.fields.supplier'),
        );
        $this->dateColumn();
        $column = CRUD::column('total');
        $column->type('number');
        $column->decimals(2);
        $column->label(
            __('received_documents.fields.total'),
        );
        $column = CRUD::column('currency');
        $column->label(
            __('received_documents.fields.currency'),
        );
        $this->ownerColumn();
    }

    protected function setupShowOperation(): void
    {
        $column = CRUD::column('supplier_logo');
        $column->type('image');
        $column->disk('public');
        $column->label(
            __('parties.fields.supplier_logo'),
        );
        $this->typeColumn();
        $this->ownerColumn();
        $column = CRUD::column('supplier_name');
        $column->type('text');
        $column->label(
            __('received_documents.fields.supplier'),
        );
        $column = CRUD::column('customer_name');
        $column->type('text');
        $column->label(
            __('received_documents.fields.customer'),
        );
        foreach (['number', 'reference'] as $name) {
            $column = CRUD::column($name);
            $column->label(
                __('received_documents.fields.' . $name),
            );
        }
        foreach (
            [
                'issue_date',
                'tax_point_date',
                'expense_date',
                'received_date',
                'due_date',
            ] as $name
        ) {
            $column = CRUD::column($name);
            $column->type('date');
            $column->label(
                __('received_documents.fields.' . $name),
            );
        }
        foreach (['is_customer_vat_payer', 'is_supplier_vat_payer'] as $name) {
            $column = CRUD::column($name);
            $column->type('boolean');
            $column->label(
                __('received_documents.fields.' . $name),
            );
        }
        $column = CRUD::column('vatLines');
        $column->type('relationship_table');
        $column->label(
            __('received_documents.fields.vat_lines'),
        );
        $column->columns(
            [
                'rate' => __('received_documents.vat_lines.fields.rate'),
                'base' => __('received_documents.vat_lines.fields.base'),
                'vat' => __('received_documents.vat_lines.fields.vat'),
            ],
        );
        $column->formatters(
            [
                'rate' => fn (ReceivedVatLine $line): string => $this->rate($line->rate),
                'base' => fn (ReceivedVatLine $line, ReceivedDocument $entry): string => $this->amount($line->base, $entry),
                'vat' => fn (ReceivedVatLine $line, ReceivedDocument $entry): string => $this->amount($line->vat, $entry),
            ],
        );
        $column = CRUD::column('total');
        $column->type('text');
        $column->label(
            __('received_documents.fields.total'),
        );
        $column->value(
            fn (ReceivedDocument $entry): string => $this->amount($entry->total, $entry),
        );
        $column = CRUD::column('lines');
        $column->type('relationship_table');
        $column->label(
            __('received_documents.fields.lines'),
        );
        $column->columns(
            [
                'description' => __('received_documents.lines.fields.description'),
                'category.name' => __('received_documents.lines.fields.category'),
                'is_small_asset' => __('received_documents.lines.fields.small_asset'),
                'rate' => __('received_documents.lines.fields.rate'),
                'amount' => __('received_documents.lines.fields.amount'),
            ],
        );
        $column->formatters(
            [
                'rate' => fn (ReceivedDocumentLine $line): string => $this->rate($line->rate),
                'amount' => fn (ReceivedDocumentLine $line, ReceivedDocument $entry): string => $this->amount($line->amount, $entry),
            ],
        );
        $column = CRUD::column('note');
        $column->label(
            __('received_documents.fields.note'),
        );
        CRUD::addColumn(
            [
                'name' => 'attachments',
                'type' => 'attachments',
                'label' => __('received_documents.fields.attachments'),
                'download_route' => 'admin.received-documents.attachments.download',
            ],
        );
    }

    /** @return array<string, string> label by type */
    private static function typeLabels(): array
    {
        $labels = [];
        foreach (ReceivedDocumentType::cases() as $type) {
            $labels[$type->value] = __('received_documents.types.' . $type->value);
        }

        return $labels;
    }

    private function typeColumn(): void
    {
        $column = CRUD::column('type');
        $column->type('text');
        $column->label(
            __('received_documents.fields.type'),
        );
        $column->value(
            fn (ReceivedDocument $entry): string => __('received_documents.types.' . $entry->type->value),
        );
        // The search would match the stored value, not the label; the type filter covers it
        $column->searchLogic(false);
    }

    /** An amount of the document in its currency, in the admin's locale. */
    private function amount(string $amount, ReceivedDocument $document): string
    {
        return $this->presenter->amount(
            Money::fromString(
                $amount,
                Currency::from($document->currency),
            ),
            App::getLocale(),
        );
    }

    /** A line of an other expense has no rate, shown as a dash. */
    private function rate(?string $rate): string
    {
        if ($rate === null) {
            return '-';
        }

        return $this->presenter->rate($rate, App::getLocale()) . ' %';
    }

    /** The DUZP of a tax document, the date of an other expense (docs/design/DESIGN_RECEIVED_DOCUMENTS.md). */
    private function dateColumn(): void
    {
        $column = CRUD::column('tax_point_date');
        $column->type('date');
        $column->label(
            __('received_documents.fields.date'),
        );
        $column->value(
            fn (ReceivedDocument $entry): ?string => ($entry->tax_point_date ?? $entry->expense_date)?->format('Y-m-d'),
        );
        // Sorting and searching need the same COALESCE, which Backpack cannot take without a query here; searching the
        // stored column alone would miss every other expense
        $column->orderable(false);
        $column->searchLogic(false);
    }

    private function ownerColumn(): void
    {
        $column = CRUD::column('user_id');
        $column->type('select');
        $column->entity('user');
        $column->attribute('name');
        $column->model(User::class);
        $column->label(
            __('received_documents.fields.user_id'),
        );
    }
}
