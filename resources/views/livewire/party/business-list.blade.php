@use('App\Application\Party\Commands\ArchiveBusiness')
@use('App\Application\Party\Commands\RestoreBusiness')
@use('App\Application\Party\Commands\UpdateBusiness')
@use('App\Domain\User\Enums\LimitedEntity')
{{-- The usage renders with the list, so archiving or restoring a row updates it --}}
<div>
    <div class="mb-6">
        <x-entity-usage :entity="LimitedEntity::BUSINESS" />
    </div>
    <x-form.card class="mb-20">
        <x-status-messages :error="$errorMessage" :success="$successMessage" />
        <x-limit-exceeded :message="$limitMessage" />
        @if ($archivingDefault !== null)
            <x-party.new-default-dialog :options="$newDefaultOptions" :archive="'archive(' . $archivingDefault . ')'" />
        @endif
        <x-party.list :parties="$businesses" show-route="frontend.businesses.show" edit-route="frontend.businesses.edit"
            route-key="business" :update-use-case="UpdateBusiness::class" :archive-use-case="ArchiveBusiness::class"
            :restore-use-case="RestoreBusiness::class" :confirm-archive="__('businesses.messages.confirm_archive')"
            :search="$search" :archived="$archived" :order-by="$orderBy" :order-asc="$orderAsc" :default-id="$defaultId"
            :empty-title="$archived ? __('businesses.titles.empty_archived') : __('businesses.titles.empty')"
            :empty-message="$archived ? '' : __('businesses.titles.empty_message')" />
    </x-form.card>
</div>
