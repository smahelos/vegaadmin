<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Application\Party\Commands\ArchiveBusiness;
use App\Application\Party\Commands\CreateBusiness;
use App\Application\Party\Commands\RestoreBusiness;
use App\Application\Party\Commands\SetDefaultBusiness;
use App\Application\Party\Commands\UpdateBusiness;
use App\Application\Party\Services\PartyLogoApplicationService;
use App\Application\Shared\Geography\Presenters\CountryOptionsPresenter;
use App\Application\Shared\Money\Presenters\CurrencyOptionsPresenter;
use App\Application\Shared\Translation\Presenters\LanguageOptionsPresenter;
use App\Application\Shared\UseCase\Contracts\AuthorizingUseCaseRunnerInterface;
use App\Domain\Party\DTO\BusinessDTO;
use App\Domain\Party\DTO\BusinessWriteData;
use App\Domain\Party\ValueObjects\BusinessId;
use App\Domain\User\Enums\LimitedEntity;
use App\Domain\User\ValueObjects\UserId;
use App\Http\Requests\Admin\ArchiveBusinessRequest;
use App\Http\Requests\Admin\BusinessRequest;
use App\Infrastructure\Forms\Party\PartyFormFields;
use App\Infrastructure\Forms\User\EntityUsageFormFields;
use App\Models\Business;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Http\Controllers\Operations\CreateOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\ShowOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\UpdateOperation;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanel;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\App;
use Prologue\Alerts\Facades\Alert;

/**
 * The users' own businesses in the admin.
 *
 * @property-read CrudPanel $crud
 */
final class BusinessCrudController extends CrudController
{
    use ConfiguresPartyCrud;
    use CreateOperation;
    use ListOperation;
    use NarrowsCrudTypes;
    use ShowOperation;
    use StoresPartyLogo;
    use UpdateOperation;

    public function __construct(
        private readonly AuthorizingUseCaseRunnerInterface $useCases,
        private readonly CountryOptionsPresenter $countries,
        private readonly LanguageOptionsPresenter $languages,
        private readonly CurrencyOptionsPresenter $currencies,
    ) {
        parent::__construct();
        $throttle = $this->middleware('throttle:create');
        $throttle->only('store');
    }

    public function setup(): void
    {
        $this->setupParty(
            Business::class,
            'business',
            'businesses',
        );
    }

    public function store(PartyLogoApplicationService $logos): RedirectResponse
    {
        $this->crud->hasAccessOrFail('create');
        $request = $this->validatedRequest(BusinessRequest::class);
        $business = $this->withStoredLogo(
            $request,
            $logos,
            null,
            fn (?string $logo): BusinessDTO => $this->useCases->run(
                $this->admin(),
                new CreateBusiness(
                    UserId::fromInt(
                        (int) $request->validated('user_id'),
                    ),
                    new BusinessWriteData(
                        $request->profile(),
                        $request->invoicing(),
                        $logo,
                    ),
                    null,
                ),
            ),
        );

        $alerts = Alert::success(
            __('backpack::crud.insert_success'),
        );
        $alerts->flash();
        $this->crud->setSaveAction();

        return $this->crud->performSaveAction($business->id->value);
    }

    public function update(PartyLogoApplicationService $logos): RedirectResponse
    {
        $this->crud->hasAccessOrFail('update');
        $request = $this->validatedRequest(BusinessRequest::class);
        $entry = $this->currentEntry(Business::class);
        $this->withStoredLogo(
            $request,
            $logos,
            $entry->logo,
            fn (?string $logo): BusinessDTO => $this->useCases->run(
                $this->admin(),
                new UpdateBusiness(
                    $this->ownerOf($entry),
                    BusinessId::fromInt($entry->id),
                    new BusinessWriteData(
                        $request->profile(),
                        $request->invoicing(),
                        $logo,
                    ),
                ),
            ),
        );

        $alerts = Alert::success(
            __('backpack::crud.update_success'),
        );
        $alerts->flash();
        $this->crud->setSaveAction();

        return $this->crud->performSaveAction($entry->id);
    }

    public function archive(ArchiveBusinessRequest $request, int $id): RedirectResponse
    {
        $businessQuery = Business::query();
        $entry = $businessQuery->findOrFail($id);
        // The route names the same use case in its `allowed` middleware: change them together
        $this->useCases->run(
            $this->admin(),
            new ArchiveBusiness(
                $this->ownerOf($entry),
                BusinessId::fromInt($entry->id),
                $request->replacement(),
            ),
        );

        return $this->redirectWithSuccess(
            __('businesses.messages.archived'),
        );
    }

    public function restore(int $id): RedirectResponse
    {
        $businessQuery = Business::query();
        $entry = $businessQuery->findOrFail($id);
        // The route names the same use case in its `allowed` middleware: change them together
        $this->useCases->run(
            $this->admin(),
            new RestoreBusiness(
                $this->ownerOf($entry),
                BusinessId::fromInt($entry->id),
            ),
        );

        return $this->redirectWithSuccess(
            __('businesses.messages.restored'),
        );
    }

    public function setDefault(int $id): RedirectResponse
    {
        $businessQuery = Business::query();
        $entry = $businessQuery->findOrFail($id);
        // The route names the same use case in its `allowed` middleware: change them together
        $this->useCases->run(
            $this->admin(),
            new SetDefaultBusiness(
                $this->ownerOf($entry),
                BusinessId::fromInt($entry->id),
            ),
        );

        return $this->redirectWithSuccess(
            __('businesses.messages.default_changed'),
        );
    }

    protected function setupListOperation(): void
    {
        $this->setupPartyList('business');
        CRUD::addButton(
            'line',
            'business_default',
            'view',
            'admin.buttons.business_default',
            'end',
        );
    }

    protected function setupShowOperation(): void
    {
        $this->setupPartyList('business');
        $column = CRUD::column('short_name');
        $column->label(
            __('parties.fields.short_name'),
        );
        $column = CRUD::column('vat_number');
        $column->label(
            __('parties.fields.vat_number'),
        );
        $column = CRUD::column('phone');
        $column->label(
            __('parties.fields.phone'),
        );
        $column = CRUD::column('note');
        $column->label(
            __('parties.fields.note'),
        );
        $column = CRUD::column('is_vat_payer');
        $column->label(
            __('businesses.fields.is_vat_payer'),
        );
        $column->type('boolean');
        $column = CRUD::column('register_entry');
        $column->label(
            __('businesses.fields.register_entry'),
        );
        $column->limit(255);
        $column = CRUD::column('document_language');
        $column->label(
            __('businesses.fields.document_language'),
        );
        $column->type('select_from_array');
        $column->options(
            $this->languageOptions(),
        );
        $column = CRUD::column('currency');
        $column->label(
            __('businesses.fields.currency'),
        );
        $column->type('select_from_array');
        $column->options(
            $this->currencies->options(App::getLocale()),
        );
        $column = CRUD::column('is_qr_payment');
        $column->label(
            __('businesses.fields.is_qr_payment'),
        );
        $column->type('boolean');
        $column = CRUD::column('logo');
        $column->label(
            __('parties.fields.logo'),
        );
        $column->type('image');
        $column->disk('public');
    }

    protected function setupCreateOperation(): void
    {
        CRUD::setValidation(BusinessRequest::class);
        CRUD::addField(
            PartyFormFields::owner(),
        );
        CRUD::addField(
            EntityUsageFormFields::field(LimitedEntity::BUSINESS),
        );
        $this->addProfileFields();
        $this->addLogoField();
        CRUD::addFields(
            PartyFormFields::invoicing(
                $this->languageOptions(),
                $this->currencies->options(App::getLocale()),
            ),
        );
    }

    protected function setupUpdateOperation(): void
    {
        CRUD::setValidation(BusinessRequest::class);
        CRUD::addField(
            EntityUsageFormFields::field(LimitedEntity::BUSINESS),
        );
        $this->addProfileFields(
            $this->currentEntry(Business::class)->address,
        );
        $this->addLogoField();
        CRUD::addFields(
            PartyFormFields::invoicing(
                $this->languageOptions(),
                $this->currencies->options(App::getLocale()),
            ),
        );
    }

    /**
     * @return array<string, string> language name by code
     */
    private function languageOptions(): array
    {
        return $this->languages->options(App::getLocale());
    }

    private function addLogoField(): void
    {
        CRUD::addFields(PartyFormFields::logo());
    }
}
