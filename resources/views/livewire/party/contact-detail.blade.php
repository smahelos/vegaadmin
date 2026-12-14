@use('App\Application\Party\Commands\ArchiveContact')
@use('App\Application\Party\Commands\RestoreContact')
@use('App\Application\Party\Commands\UpdateContact')
@use('App\Application\Party\Queries\ListBankAccounts')
<div>
    <div class="mb-6 flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <h1 class="main_title text-2xl md:text-3xl font-bold text-gray-900 dark:text-white leading-tight pt-3">
            <span class="text-base font-medium">{{ __('contacts.entity.singular') }}</span>
            {{ $contact->profile->name }}
            @if ($contact->isArchived())
                <span class="ml-2 align-middle rounded-full bg-gray-200 px-3 py-1 text-sm font-semibold text-gray-700">{{ __('parties.statuses.archived') }}</span>
            @endif
        </h1>
        <div class="flex flex-wrap items-center gap-2 md:gap-4">
            <x-back-button />
            <x-icon-button icon="fa-list" :label="__('contacts.actions.back_to_list')"
                :href="route('frontend.contacts.index', ['locale' => App::getLocale()])" />
            @allowed(UpdateContact::class)
                <x-icon-button icon="fa-pencil-alt" tone="pink" :label="__('general.actions.edit')"
                    :href="route('frontend.contacts.edit', ['locale' => App::getLocale(), 'contact' => $contact->id->value])" />
            @endallowed
            @if ($contact->isArchived())
                @allowed(RestoreContact::class)
                    <x-icon-button icon="fa-undo" tone="emerald" :label="__('parties.actions.restore')" wire:click="restore" />
                @endallowed
            @else
                @allowed(ArchiveContact::class)
                    <x-icon-button icon="fa-archive" tone="orange" :label="__('parties.actions.archive')"
                        wire:click="askArchive" />
                @endallowed
            @endif
        </div>
    </div>

    <x-status-messages :error="$errorMessage" :success="$successMessage" />
    <x-limit-exceeded :message="$limitMessage" />

    <div class="grid grid-cols-1 md:grid-cols-2 gap-8 mb-8">
        <x-detail.card :title="__('parties.sections.basic')" :badge="__('contacts.entity.singular')">
            <x-party.basic-profile :profile="$contact->profile">
                <x-detail.item class="md:col-span-2" accent="border-yellow-500" :label="__('contacts.fields.contact_person')">{{ $contact->contactPerson }}</x-detail.item>
                <x-party.logo-profile :logo="$contact->logo" />
            </x-party.basic-profile>
        </x-detail.card>
        <x-detail.card :title="__('parties.sections.billing')">
            <x-party.billing-profile :profile="$contact->profile" :countries="$countries" />
            <x-detail.item class="mt-4" accent="border-purple-500" :label="__('contacts.fields.is_vat_payer')">
                {{ $contact->vatPayer ? __('general.placeholders.yes') : __('general.placeholders.no') }}
            </x-detail.item>
        </x-detail.card>
    </div>

    @if ($archiving !== null)
        <x-archive-dialog :label="__('parties.actions.archive')" :message="__('contacts.messages.confirm_archive')" />
    @endif

    @allowed(ListBankAccounts::class)
        <livewire:party.bank-accounts owner-type="contact" :owner-id="$contact->id->value" />
    @endallowed
</div>
