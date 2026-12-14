<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Application\ReceivedDocument\Commands\CreateReceivedDocument;
use App\Application\ReceivedDocument\Commands\DeleteReceivedDocument;
use App\Application\ReceivedDocument\Commands\UpdateReceivedDocument;
use App\Application\ReceivedDocument\Queries\GetAnyReceivedDocumentAttachment;
use App\Application\ReceivedDocument\Queries\ListSelectableReceivedDocumentCategories;
use App\Application\Shared\Geography\Presenters\CountryOptionsPresenter;
use App\Application\Shared\Money\Presenters\CurrencyOptionsPresenter;
use App\Application\Shared\UseCase\Contracts\AuthorizingUseCaseRunnerInterface;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentId;
use App\Domain\User\Enums\Permission;
use App\Domain\User\ValueObjects\UserId;
use App\Http\Requests\Admin\ReceivedDocumentCategorySelectionRequest;
use App\Http\Requests\Admin\ReceivedDocumentRequest;
use App\Http\Requests\Party\AdminDocumentPartyInput;
use App\Http\Resources\Admin\ReceivedDocumentCategoryOptionResource;
use App\Http\Support\AttachmentDownload;
use App\Infrastructure\Forms\Party\PartyFormFields;
use App\Infrastructure\Forms\ReceivedDocument\ReceivedDocumentFormFields;
use App\Infrastructure\Forms\Shared\StatusFormFields;
use App\Models\ReceivedDocument;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Http\Controllers\Operations\CreateOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\DeleteOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\ShowOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\UpdateOperation;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanel;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;
use Backpack\CRUD\app\Library\Widget;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\App;
use Prologue\Alerts\Facades\Alert;

/**
 * Class ReceivedDocumentCrudController
 *
 * @property-read CrudPanel $crud
 */
final class ReceivedDocumentCrudController extends CrudController
{
    use CreateOperation;
    use DeleteOperation;
    use GatesCrudOperations;
    use ListOperation;
    use NarrowsCrudTypes;
    use ShowOperation;
    use UpdateOperation;

    public function __construct(
        private readonly AuthorizingUseCaseRunnerInterface $useCases,
        private readonly CountryOptionsPresenter $countries,
        private readonly CurrencyOptionsPresenter $currencies,
    ) {
        parent::__construct();
        $throttle = $this->middleware('throttle:create');
        $throttle->only('store');
    }

    /**
     * Configure the CrudPanel object. Apply settings to all operations.
     */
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
                'create' => Permission::RECEIVED_DOCUMENT_CREATE,
                'update' => Permission::RECEIVED_DOCUMENT_UPDATE,
                'delete' => Permission::RECEIVED_DOCUMENT_DELETE,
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

    /** The categories the form offers for the chosen owner. */
    public function categories(ReceivedDocumentCategorySelectionRequest $request): AnonymousResourceCollection
    {
        // The route names the same use case in its `allowed` middleware: change them together
        $categories = $this->useCases->run(
            $this->admin(),
            new ListSelectableReceivedDocumentCategories(
                $request->owner(),
                $request->term(),
                $request->kept(),
            ),
        );

        return ReceivedDocumentCategoryOptionResource::collection($categories);
    }

    /**
     * Define what happens when the List operation is loaded.
     *
     * @see  https://backpackforlaravel.com/docs/crud-operation-list-entries
     */
    protected function setupListOperation(): void
    {
        $column = CRUD::column('date');
        $column->label(
            __('received_documents.fields.date'),
        );
        $column->type('date');

        $column = CRUD::column('reference_number');
        $column->label(
            __('received_documents.fields.reference_number'),
        );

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

        $column = CRUD::column('category');
        $column->label(
            __('received_documents.fields.category_id'),
        );
        $column->type('relationship');
        $column->attribute('name');

        $column = CRUD::column('amount');
        $column->label(
            __('received_documents.fields.amount'),
        );
        $column->type('number');
        $column->prefix('');

        $column = CRUD::column('currency');
        $column->label(
            __('received_documents.fields.currency'),
        );

        $column = CRUD::column('status');
        $column->label(
            __('received_documents.fields.status_id'),
        );
        $column->type('relationship');
        $column->attribute('name');

        $column = CRUD::column('description');
        $column->label(
            __('received_documents.fields.description'),
        );
        $column->type('text');
        $column->limit(80);
        $column->escaped(true);

        $column = CRUD::column('attachments');
        $column->label(
            __('received_documents.fields.attachments'),
        );
        $column->type('closure');
        $column->function(
            function ($entry) {
                if (!is_array($entry->attachments)) {
                    return '';
                }
                $fileNames = array_map(
                    function ($path) {
                        return basename($path);
                    },
                    $entry->attachments,
                );

                return implode(', ', $fileNames);
            },
        );
        $column->limit(50);

        // Filters
        $filter = CRUD::filter('date');
        $filter->type('datepicker_range');
        $filter->label(
            __('received_documents.filters.date_range'),
        );
        $filter->whenActive(
            function ($value): void {
                $dates = json_decode($value);
                CRUD::addClause(
                    'where',
                    'date',
                    '>=',
                    $dates->from,
                );
                CRUD::addClause(
                    'where',
                    'date',
                    '<=',
                    $dates->to,
                );
            },
        );

        CRUD::addFilter(
            ReceivedDocumentFormFields::supplierFilter(),
            PartyFormFields::contactNames(),
        );
        CRUD::addFilter(
            ReceivedDocumentFormFields::categoryFilter(),
            ReceivedDocumentFormFields::categoryNames(),
        );
        CRUD::addFilter(
            ReceivedDocumentFormFields::statusFilter(),
            StatusFormFields::names('expense-statuses'),
        );
    }

    /**
     * Define what happens when the Create operation is loaded.
     *
     * @see https://backpackforlaravel.com/docs/crud-operation-create
     */
    protected function setupCreateOperation(): void
    {
        CRUD::setValidation(ReceivedDocumentRequest::class);
        $countries = $this->countries->options(App::getLocale());
        CRUD::addFields(
            ReceivedDocumentFormFields::fields(
                $countries,
                $this->currencies->options(App::getLocale()),
                CRUD::getCurrentOperation() === 'update' ? CRUD::getCurrentEntry() : null,
            ),
        );
        $widget = Widget::add();
        $widget->type('script');
        $widget->content(
            asset('assets/js/admin/forms/expense-tax-calculator.js'),
        );
    }

    public function store(): RedirectResponse
    {
        $this->crud->hasAccessOrFail('create');
        $request = $this->validatedRequest(ReceivedDocumentRequest::class);
        $receivedDocument = $this->useCases->run(
            $this->admin(),
            new CreateReceivedDocument(
                $request->owner(),
                $request->toWriteData(),
            ),
        );

        return $this->saved('received_documents.messages.created', $receivedDocument->id->value);
    }

    public function update(): RedirectResponse
    {
        $this->crud->hasAccessOrFail('update');
        $stored = $this->currentEntry(ReceivedDocument::class);
        // The owner field is disabled on edit (ReceivedDocumentFormFields), so the stored owner is validated and kept
        $httpRequest = $this->crud->getRequest();
        $httpRequest->merge(['user_id' => $stored->user_id]);
        $httpRequest->attributes->set(AdminDocumentPartyInput::STORED_CONTACT, $stored->contact_id);
        $request = $this->validatedRequest(ReceivedDocumentRequest::class);
        $receivedDocument = $this->useCases->run(
            $this->admin(),
            new UpdateReceivedDocument(
                $request->owner(),
                ReceivedDocumentId::fromInt((int) $this->crud->getCurrentEntryId()),
                $request->toWriteData(),
            ),
        );

        return $this->saved('received_documents.messages.updated', $receivedDocument->id->value);
    }

    public function destroy(int|string $id): string
    {
        $this->crud->hasAccessOrFail('delete');
        $entry = $this->currentEntry(ReceivedDocument::class);
        $this->useCases->run(
            $this->admin(),
            new DeleteReceivedDocument(
                UserId::fromInt($entry->user_id),
                ReceivedDocumentId::fromInt($entry->id),
            ),
        );

        return '1';
    }

    private function saved(string $message, int $id): RedirectResponse
    {
        $alerts = Alert::success(
            __($message),
        );
        $alerts->flash();
        $this->crud->setSaveAction();

        return $this->crud->performSaveAction($id);
    }

    /**
     * Define what happens when the Update operation is loaded.
     *
     * @see https://backpackforlaravel.com/docs/crud-operation-update
     */
    protected function setupUpdateOperation(): void
    {
        $this->setupCreateOperation();
    }

    /**
     * Configure the Show operation.
     */
    protected function setupShowOperation(): void
    {
        $column = CRUD::column('supplier_logo');
        $column->type('image');
        $column->disk('public');
        $column->label(
            __('parties.fields.supplier_logo'),
        );
        // Re-use most of the same columns from list operation
        $this->setupListOperation();
        $this->crud->modifyColumn(
            'attachments',
            [
                'type' => 'attachments',
                'download_route' => 'admin.received-documents.attachments.download',
            ],
        );

        // Also ensure description is properly displayed if null
        $columns = collect($this->crud->columns());
        if ($columns->firstWhere('name', 'description')) {
            $this->crud->modifyColumn(
                'description',
                [
                    'escaped' => true,
                    'type' => 'closure',
                    'function' => function ($entry) {
                        return $entry->description ?? '';
                    },
                ],
            );
        }
    }
}
