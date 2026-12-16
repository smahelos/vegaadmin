{{-- The dialogs of x-party.document-parties, rendered outside the document's form so Enter applies the dialog,
     not the whole document. Cancel restores the values the group had when the dialog opened --}}
@props([
    'editing',
    'counterpartyLabel',
    'contactHint',
    'countries',
    'banks',
    'registerMessage' => null,
])

@if ($editing === 'counterparty')
    <x-dialog :title="$counterpartyLabel" close="cancelParty" wide
        :description="$contactHint">
        <form wire:submit="applyParty" class="space-y-5">
            <x-party.document-contact-fields form="counterparty" names="counterparty" />
            <x-party.billing-fields :countries="$countries" :register-message="$registerMessage" form="counterparty"
                look-up="lookUpCounterparty" required />
            <x-dialog-actions close="cancelParty" :label="__('general.actions.confirm')" />
        </form>
    </x-dialog>
@elseif ($editing === 'account')
    <x-dialog :title="__('parties.sections.supplier_account')" :description="__('parties.hints.document_one_off_account')" close="cancelParty" wide>
        <form wire:submit="applyParty" class="space-y-5">
            <x-party.bank-account-fields :bank-options="$banks" :countries="$countries" :labelled="false" />
            <x-dialog-actions close="cancelParty" :label="__('general.actions.confirm')" />
        </form>
    </x-dialog>
@endif
