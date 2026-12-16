@use('App\Application\Party\Commands\CreateContact')
{{-- The parties of a Livewire document form using SelectsDocumentParties: the own business, and the counterparty picked from the contacts or entered once with its account.
     The counterparty and a one-off account, used when no account of the contact is selected, show as a summary; their fields are edited in x-party.document-party-dialogs --}}
@props([
    'businessLabel',
    'counterpartyLabel',
    'counterparty',
    'account',
    'businesses',
    'businessProfile',
    'contact',
    'contactSearched',
    'contactResults',
    'existingContact',
    'accounts',
    'accountSelected',
    'countries',
])

<div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
    <x-form.card :title="$businessLabel">
        <x-form.select model="businessId" :label="__('parties.fields.business')" :options="$businesses"
            :placeholder="__('parties.placeholders.select_business')" live required />
        @if ($businessProfile)
            <x-party.document-party-summary class="mt-5" filled>
                <p class="font-semibold text-gray-900 dark:text-white">{{ $businessProfile->name }}</p>
                <p class="flex flex-wrap gap-x-4">
                    @if ($businessProfile->registrationNumber)
                        <span>{{ __('parties.fields.company_number') }} {{ $businessProfile->registrationNumber->number }}</span>
                    @endif
                    @if ($businessProfile->vatNumber)
                        <span>{{ __('parties.fields.vat_number') }} {{ $businessProfile->vatNumber->value }}</span>
                    @endif
                </p>
                @if ($businessProfile->address)
                    <p>{{ $businessProfile->address->street }}, {{ $businessProfile->address->postalCode }} {{ $businessProfile->address->city }}, {{ $countries[$businessProfile->address->country->value] ?? $businessProfile->address->country->value }}</p>
                @endif
            </x-party.document-party-summary>
        @endif
    </x-form.card>

    <x-form.card :title="$counterpartyLabel">
        <div class="space-y-5">
            @if ($contact)
                <div class="flex flex-wrap items-center gap-3 rounded-sm border border-indigo-100 bg-indigo-50 p-3 text-sm dark:border-gray-600 dark:bg-gray-700">
                    <span class="font-semibold text-gray-900 dark:text-white">{{ $contact->profile->name }}</span>
                    @if ($contact->isArchived())
                        <span class="text-gray-500 dark:text-gray-400">({{ __('parties.statuses.archived') }})</span>
                    @endif
                    <button type="button" wire:click="clearContact" class="underline cursor-pointer dark:text-gray-200">{{ __('parties.actions.clear_contact') }}</button>
                </div>
            @else
                <div>
                    <label for="contactQuery" class="block text-base font-medium text-gray-900 dark:text-white mb-2">{{ __('parties.fields.contact') }}</label>
                    <input type="search" id="contactQuery" wire:model.live.debounce.300ms="contactQuery" autocomplete="off"
                        placeholder="{{ __('parties.placeholders.search_contact') }}"
                        class="form-input block w-full rounded-sm border-blue-100 focus:border-indigo-600 focus:ring-indigo-600 text-base px-4 py-2 bg-blue-50 dark:bg-gray-700 dark:text-gray-200 dark:border-gray-600">
                    @if ($contactSearched)
                        <ul class="mt-1 rounded-sm border border-blue-100 bg-white shadow dark:border-gray-600 dark:bg-gray-800">
                            @forelse ($contactResults as $result)
                                <li>
                                    <button type="button" wire:click="selectContact({{ $result->id->value }})"
                                        class="block w-full px-4 py-2 text-left text-sm hover:bg-indigo-50 dark:text-gray-200 dark:hover:bg-gray-700 cursor-pointer">
                                        {{ $result->profile->name }}
                                        @if ($result->profile->registrationNumber)
                                            <span class="text-gray-500 dark:text-gray-400">· {{ $result->profile->registrationNumber->number }}</span>
                                        @endif
                                    </button>
                                </li>
                            @empty
                                <li class="px-4 py-2 text-sm text-gray-500 dark:text-gray-400">{{ __('parties.messages.no_contacts_found') }}</li>
                            @endforelse
                        </ul>
                    @endif
                    <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">{{ __('parties.hints.document_contact_manual') }}</p>
                </div>
            @endif
            @error('contactId')
                <p class="text-sm text-red-600">{{ $message }}</p>
            @enderror

            <x-party.document-party-summary :filled="trim($counterparty->name) !== ''" :invalid="$errors->has('counterparty.*')" group="counterparty">
                <p class="font-semibold text-gray-900 dark:text-white">{{ $counterparty->name }}</p>
                <p class="flex flex-wrap gap-x-4">
                    @if ($counterparty->companyNumber !== '')
                        <span>{{ __('parties.fields.company_number') }} {{ $counterparty->companyNumber }}</span>
                    @endif
                    @if ($counterparty->vatNumber !== '')
                        <span>{{ __('parties.fields.vat_number') }} {{ $counterparty->vatNumber }}</span>
                    @endif
                </p>
                @if ($counterparty->street !== '')
                    <p>{{ $counterparty->street }}, {{ $counterparty->postalCode }} {{ $counterparty->city }}, {{ $countries[$counterparty->country] ?? $counterparty->country }}</p>
                @endif
            </x-party.document-party-summary>

            @if ($contact === null)
                @allowed(CreateContact::class)
                    <x-form.checkbox model="saveToContacts" :label="__('parties.fields.save_to_contacts')" live />
                    @if ($existingContact)
                        <div class="rounded-sm border border-yellow-200 bg-yellow-50 p-4 text-sm text-yellow-800 dark:bg-yellow-900/30 dark:text-yellow-200">
                            <p>{{ __('parties.messages.contact_exists', ['name' => $existingContact->name]) }}</p>
                            @unless ($existingContact->archived)
                                <button type="button" wire:click="linkContact({{ $existingContact->id->value }})" class="mt-2 font-semibold underline cursor-pointer">
                                    {{ __('parties.actions.use_contact') }}
                                </button>
                            @endunless
                        </div>
                    @endif
                @endallowed
            @endif

            <h3 class="text-lg font-semibold text-gray-900 dark:text-white pt-2">{{ __('parties.sections.supplier_account') }}</h3>
            @if ($contact)
                <x-form.select model="bankAccountId" :label="__('parties.bank_accounts.entity.singular')" :options="$accounts"
                    :placeholder="__('parties.placeholders.one_off_account')" live />
            @endif
            @unless ($accountSelected)
                <x-party.document-party-summary :filled="$account->isFilled()" :invalid="$errors->has('account.*')" group="account"
                    :empty="__('parties.placeholders.no_account')">
                    @if ($account->iban !== '')
                        <p class="font-semibold text-gray-900 dark:text-white">{{ $account->iban }}</p>
                    @else
                        <p class="font-semibold text-gray-900 dark:text-white">{{ $account->number }}/{{ $account->bankCode }}</p>
                    @endif
                    @if ($account->bankName !== '')
                        <p>{{ $account->bankName }}</p>
                    @endif
                </x-party.document-party-summary>
            @endunless
        </div>
    </x-form.card>
</div>
