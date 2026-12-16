@use('App\Application\Party\Commands\ArchiveContact')
@use('App\Application\Party\Commands\RestoreContact')
@use('App\Application\Party\Commands\UpdateContact')
@use('App\Domain\User\Enums\LimitedEntity')
{{-- The usage renders with the list, so archiving or restoring a row updates it --}}
<div>
    <div class="mb-6">
        <x-entity-usage :entity="LimitedEntity::CONTACT" />
    </div>
    <x-archive-switch :archived="$archived" :active-label="__('parties.filters.active')"
        :archived-label="__('parties.filters.archived')" />
    <x-form.card class="mb-8">
        <x-status-messages :error="$errorMessage" :success="$successMessage" />
        <x-limit-exceeded :message="$limitMessage" />
        <x-party.list :parties="$contacts" show-route="frontend.contacts.show" edit-route="frontend.contacts.edit"
            route-key="contact" :update-use-case="UpdateContact::class" :archive-use-case="ArchiveContact::class"
            :restore-use-case="RestoreContact::class"
            :search="$search" :archived="$archived" :order-by="$orderBy" :order-asc="$orderAsc"
            :empty-title="$archived ? __('contacts.titles.empty_archived') : __('contacts.titles.empty')"
            :empty-message="$archived ? '' : __('contacts.titles.empty_message')" />
    </x-form.card>
    @if ($archiving !== null)
        <x-archive-dialog :label="__('parties.actions.archive')" :message="__('contacts.messages.confirm_archive')" />
    @endif
</div>
