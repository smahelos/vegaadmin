@use('App\Domain\ReceivedDocument\Enums\ReceivedDocumentType')
<div>
    <x-status-messages :error="$errorMessage" />
    <x-limit-exceeded :message="$limitMessage" />

    <form wire:submit="save" class="space-y-6">
        <div>
            <x-tabs>
                @foreach ($types as $type => $label)
                    <x-tab :active="$details->type === $type" wire:click="$set('details.type', '{{ $type }}')">{{ $label }}</x-tab>
                @endforeach
            </x-tabs>
            <x-form.card :title="__('received_documents.sections.document')">
                @error('details.type')
                    <p class="mb-3 text-sm text-red-600">{{ $message }}</p>
                @enderror
                <div class="space-y-5">
                    @if ($details->isTaxDocument())
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                            <x-form.input model="details.number" :label="__('received_documents.fields.number')" required />
                            <x-form.input model="details.reference" :label="__('received_documents.fields.reference')" />
                            <x-form.select model="details.currency" :label="__('received_documents.fields.currency')" :options="$currencies" live required />
                            <x-form.input type="date" model="details.issueDate" :label="__('received_documents.fields.issue_date')" required />
                            <x-form.input type="date" model="details.taxPointDate" :label="__('received_documents.fields.tax_point_date')"
                                :hint="__('received_documents.hints.tax_point_date')" />
                            @if ($details->hasVat())
                                <x-form.input type="date" model="details.receivedDate" :label="__('received_documents.fields.received_date')" required />
                            @endif
                            @if ($details->documentType() === ReceivedDocumentType::RECEIVED_INVOICE)
                                <x-form.input type="date" model="details.dueDate" :label="__('received_documents.fields.due_date')" />
                            @endif
                            @unless ($details->hasVat())
                                <x-form.input model="details.total" inputmode="decimal" :label="__('received_documents.fields.total')" required />
                            @endunless
                        </div>
                        <div class="flex flex-col md:flex-row gap-6">
                            <x-form.checkbox model="details.customerVatPayer" :label="__('received_documents.fields.is_customer_vat_payer')" live />
                            <x-form.checkbox model="details.supplierVatPayer" :label="__('received_documents.fields.is_supplier_vat_payer')" live />
                        </div>
                    @elseif ($details->type !== '')
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                            <x-form.input type="date" model="details.expenseDate" :label="__('received_documents.fields.expense_date')" required />
                            <x-form.input model="details.reference" :label="__('received_documents.fields.reference')" />
                            <x-form.select model="details.currency" :label="__('received_documents.fields.currency')" :options="$currencies" live required />
                            <x-form.input model="details.total" inputmode="decimal" :label="__('received_documents.fields.total')" required />
                        </div>
                    @endif
                </div>
            </x-form.card>
        </div>

        @if ($details->type !== '')
            <x-party.document-parties :business-label="__('received_documents.fields.customer')"
                :counterparty-label="$details->isTaxDocument() ? __('received_documents.fields.supplier') : __('received_documents.fields.payee')"
                :counterparty="$counterparty" :account="$account"
                :businesses="$businesses" :business-profile="$businessProfile" :contact="$contact" :contact-searched="$contactSearched" :contact-results="$contactResults"
                :existing-contact="$existingContact" :accounts="$accounts" :account-selected="$bankAccountId !== null" :countries="$countries" />

            @if ($details->hasVat())
                <x-form.card :title="__('received_documents.fields.vat_lines')">
                    @if ($details->isReceipt())
                        <p class="mb-4 text-sm text-gray-600 dark:text-gray-400">{{ __('received_documents.hints.receipt_total') }}</p>
                    @endif
                    @error('details.vatLines')
                        <p class="mb-3 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                    <div class="space-y-3">
                        @foreach ($details->vatLines as $index => $vatLine)
                            <div wire:key="vat-line-{{ $index }}" class="grid grid-cols-2 md:grid-cols-12 gap-3 items-end">
                                <x-form.select class="md:col-span-2" model="details.vatLines.{{ $index }}.rate" :label="__('received_documents.vat_lines.fields.rate')"
                                    :options="$taxRates" live required />
                                @if ($details->isReceipt())
                                    <x-form.input class="md:col-span-3" model="details.vatLines.{{ $index }}.total" inputmode="decimal"
                                        :label="__('received_documents.vat_lines.fields.total')" />
                                @endif
                                <x-form.input class="md:col-span-3" model="details.vatLines.{{ $index }}.base" inputmode="decimal"
                                    :label="__('received_documents.vat_lines.fields.base')" required />
                                <x-form.input class="md:col-span-3" model="details.vatLines.{{ $index }}.vat" inputmode="decimal"
                                    :label="__('received_documents.vat_lines.fields.vat')" required />
                                @if (count($details->vatLines) > 1)
                                    <div class="md:col-span-1 text-right">
                                        <button type="button" wire:click="removeVatLine({{ $index }})" aria-label="{{ __('received_documents.actions.remove_vat_line') }}"
                                            class="px-3 py-2 text-rose-700 dark:text-rose-300 cursor-pointer"><i class="fas fa-trash"></i></button>
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                    <button type="button" wire:click="addVatLine"
                        class="mt-4 px-4 py-2 text-sm border border-gray-300 dark:border-gray-500 rounded-md text-gray-700 dark:text-gray-200 hover:bg-gray-200 dark:hover:bg-gray-700 cursor-pointer">
                        <i class="fas fa-plus mr-1"></i>{{ __('received_documents.actions.add_vat_line') }}
                    </button>
                </x-form.card>
            @endif

            <x-form.card :title="__('received_documents.fields.lines')">
                <p class="mb-4 text-sm text-gray-600 dark:text-gray-400">{{ __('received_documents.hints.lines') }}</p>
                @error('details.lines')
                    <p class="mb-3 text-sm text-red-600">{{ $message }}</p>
                @enderror
                <div class="space-y-3">
                    @foreach ($details->lines as $index => $line)
                        <div wire:key="line-{{ $index }}" class="grid grid-cols-2 md:grid-cols-12 gap-3 items-start">
                            <x-form.input :class="$details->hasVat() ? 'col-span-2 md:col-span-3' : 'col-span-2 md:col-span-4'" model="details.lines.{{ $index }}.description"
                                :label="__('received_documents.lines.fields.description')" required />
                            <x-form.select class="col-span-2 md:col-span-3" model="details.lines.{{ $index }}.category_id"
                                :label="__('received_documents.lines.fields.category')" :options="$categories + array_intersect_key($archivedCategories, [$line['category_id'] => true])"
                                :placeholder="__('received_documents.placeholders.category')" required />
                            @if ($details->hasVat())
                                <x-form.select class="md:col-span-2" model="details.lines.{{ $index }}.rate" :label="__('received_documents.lines.fields.rate')"
                                    :options="$taxRates" required />
                            @endif
                            <x-form.input :class="$details->hasVat() ? 'md:col-span-2' : 'md:col-span-3'" model="details.lines.{{ $index }}.amount" inputmode="decimal"
                                :label="__('received_documents.lines.fields.amount')" required />
                            {{-- md:mt-8 is the height of the inputs' labels, so the checkbox sits on the line of the inputs --}}
                            <div class="md:col-span-2 md:mt-8 min-h-10.5 flex items-center justify-between gap-2">
                                <x-form.checkbox class="whitespace-nowrap" model="details.lines.{{ $index }}.small_asset" :label="__('received_documents.lines.fields.small_asset')" />
                                @if (count($details->lines) > 1)
                                    <button type="button" wire:click="removeLine({{ $index }})" aria-label="{{ __('received_documents.actions.remove_line') }}"
                                        class="px-3 py-2 text-rose-700 dark:text-rose-300 cursor-pointer"><i class="fas fa-trash"></i></button>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
                <button type="button" wire:click="addLine"
                    class="mt-4 px-4 py-2 text-sm border border-gray-300 dark:border-gray-500 rounded-md text-gray-700 dark:text-gray-200 hover:bg-gray-200 dark:hover:bg-gray-700 cursor-pointer">
                    <i class="fas fa-plus mr-1"></i>{{ __('received_documents.actions.add_line') }}
                </button>
            </x-form.card>

            <x-form.card :title="__('received_documents.fields.attachments')">
                <ul class="space-y-2 text-sm text-gray-900 dark:text-gray-100">
                    @foreach ($attachments as $path => $name)
                        <li wire:key="attachment-{{ $name }}" class="flex items-center gap-3">
                            <i class="fas fa-paperclip text-gray-500"></i>{{ $name }}
                            <button type="button" wire:click="removeAttachment(@js($path))" class="text-rose-700 dark:text-rose-300 hover:underline cursor-pointer">
                                {{ __('received_documents.actions.remove_attachment') }}
                            </button>
                        </li>
                    @endforeach
                    @foreach ($uploads as $index => $upload)
                        <li wire:key="upload-{{ $index }}" class="flex items-center gap-3">
                            <i class="fas fa-paperclip text-gray-500"></i>{{ $upload->getClientOriginalName() }}
                            <button type="button" wire:click="removeUpload({{ $index }})" class="text-rose-700 dark:text-rose-300 hover:underline cursor-pointer">
                                {{ __('received_documents.actions.remove_attachment') }}
                            </button>
                        </li>
                        @error('uploads.' . $index)
                            <li class="text-sm text-red-600">{{ $message }}</li>
                        @enderror
                    @endforeach
                </ul>
                <x-form.file-drop class="mt-4" model="newUploads" :label="__('received_documents.actions.upload_attachments')"
                    :hint="__('received_documents.hints.attachments')" accept=".pdf,.jpg,.jpeg,.png" multiple />
                @error('newUploads')
                    <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                @enderror
                @error('newUploads.*')
                    <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </x-form.card>

            <x-form.card>
                <x-form.textarea model="details.note" :label="__('received_documents.fields.note')" />
            </x-form.card>
        @endif

        {{-- Saving waits for the attachments still uploading, which reach $uploads only when done --}}
        <x-form.actions :cancel-href="$cancelHref" :cancel-label="__('general.actions.cancel')" :submit-label="__('general.actions.save')"
            target="save, newUploads" />
    </form>

    <x-party.document-party-dialogs :editing="$editingParty"
        :counterparty-label="$details->isTaxDocument() ? __('received_documents.fields.supplier') : __('received_documents.fields.payee')"
        :contact-hint="$contactHint" :countries="$countries" :banks="$banks" :register-message="$counterpartyRegisterMessage" />
</div>
