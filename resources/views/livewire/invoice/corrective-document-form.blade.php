<div>
    <x-status-messages :error="$errorMessage" />

    <form wire:submit="save" class="space-y-6">
        <x-form.card :title="__('corrective_documents.sections.corrected_invoice')">
            <p class="text-gray-700 dark:text-gray-300">
                {{ __('corrective_documents.hints.corrected_invoice', [
                    'number' => $form->invoice->issue?->number->value,
                    'date' => $form->invoice->issue === null ? '' : $presenter->date($form->invoice->issue->date, $locale),
                ]) }}
                <a href="{{ route('frontend.invoice.show', ['locale' => $locale, 'id' => $form->invoice->id->value]) }}"
                    class="text-indigo-600 hover:underline dark:text-indigo-400">{{ __('corrective_documents.actions.open_invoice') }}</a>
            </p>
            <x-form.textarea class="mt-5" model="reason" :label="__('corrective_documents.fields.reason') . ' *'"
                :hint="__('corrective_documents.hints.reason')" />
        </x-form.card>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <x-form.card :title="__('corrective_documents.fields.supplier')">
                <p class="text-gray-700 dark:text-gray-300">{{ $form->invoice->parties->supplier->name }}</p>
                @if($reloadBusiness)
                <p class="mt-3 text-sm text-green-600">{{ __('corrective_documents.messages.business_reloaded') }}</p>
                @else
                <button type="button" wire:click="reloadBusinessData"
                    class="mt-3 px-4 py-2 text-sm border border-gray-300 dark:border-gray-500 rounded-md text-gray-700 dark:text-gray-200 hover:bg-gray-200 dark:hover:bg-gray-700 cursor-pointer">
                    {{ __('corrective_documents.actions.reload_business') }}
                </button>
                <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">{{ __('corrective_documents.hints.reload_business') }}</p>
                @endif
            </x-form.card>

            <x-form.card :title="__('corrective_documents.fields.customer')">
                <div class="space-y-5">
                    <x-party.document-contact-fields form="party" names="customer" />
                    <x-party.billing-fields :countries="$countries" :register-message="$registerMessage" />
                </div>
            </x-form.card>
        </div>

        <x-form.card :title="__('corrective_documents.sections.lines')">
            <p class="mb-4 text-sm text-gray-600 dark:text-gray-400">{{ __('corrective_documents.hints.lines') }}</p>
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm text-gray-900 dark:text-gray-100">
                    <thead>
                        <tr class="text-left text-gray-600 dark:text-gray-400 border-b border-gray-200 dark:border-gray-700">
                            <th class="py-2 pr-4">{{ __('corrective_documents.fields.item_name') }}</th>
                            <th class="py-2 pr-4 text-right">{{ __('corrective_documents.fields.item_price') }}</th>
                            @if($vatPayer)
                            <th class="py-2 pr-4 text-right">{{ __('invoices.vat_lines.fields.rate') }}</th>
                            @endif
                            <th class="py-2 pr-4 text-right">{{ __('corrective_documents.fields.current_quantity') }}</th>
                            <th class="py-2 pr-4">{{ __('corrective_documents.fields.new_quantity') }}</th>
                            <th class="py-2"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($form->state->lines() as $current)
                        <tr wire:key="line-{{ $current->line->id->value }}" @class([
                            'border-b border-gray-100 dark:border-gray-700',
                            'bg-rose-50 dark:bg-rose-950/40' => $statuses[$current->line->id->value] === 'cancelled',
                            'bg-amber-50 dark:bg-amber-950/40' => $statuses[$current->line->id->value] === 'changed',
                        ])>
                            <td class="py-2 pr-4 text-gray-900 dark:text-white">
                                {{ $current->line->name }}
                                @if($statuses[$current->line->id->value] === 'cancelled')
                                <span class="ml-2 text-xs font-semibold text-rose-700 dark:text-rose-300">{{ __('corrective_documents.statuses.cancelled') }}</span>
                                @elseif($statuses[$current->line->id->value] === 'changed')
                                <span class="ml-2 text-xs font-semibold text-amber-700 dark:text-amber-300">{{ __('corrective_documents.statuses.changed') }}</span>
                                @endif
                            </td>
                            <td class="py-2 pr-4 text-right whitespace-nowrap">{{ $presenter->money($current->line->price, $locale) }}</td>
                            @if($vatPayer)
                            <td class="py-2 pr-4 text-right">{{ $presenter->number($current->line->taxRate, $locale) }}%</td>
                            @endif
                            <td class="py-2 pr-4 text-right whitespace-nowrap">{{ $presenter->number($current->quantity->decimal(), $locale) }} {{ __('invoices.units.' . $current->line->unit->value) }}</td>
                            <td class="py-2 pr-4">
                                <input type="text" inputmode="decimal" wire:model.live.blur="quantities.{{ $current->line->id->value }}"
                                    aria-label="{{ __('corrective_documents.fields.new_quantity') }}"
                                    class="form-input w-28 rounded-sm border-blue-100 focus:border-indigo-600 focus:ring-indigo-600 px-3 py-1 bg-blue-50 dark:bg-gray-700 dark:text-gray-200 dark:border-gray-600">
                                @error('quantities.' . $current->line->id->value)
                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                @enderror
                            </td>
                            <td class="py-2 text-right whitespace-nowrap">
                                @if($statuses[$current->line->id->value] === 'unchanged')
                                <button type="button" wire:click="cancelLine({{ $current->line->id->value }})"
                                    class="font-medium text-rose-700 dark:text-rose-400 hover:underline cursor-pointer">{{ __('corrective_documents.actions.cancel_line') }}</button>
                                @else
                                <button type="button" wire:click="restoreLine({{ $current->line->id->value }})"
                                    class="text-indigo-600 dark:text-indigo-400 hover:underline cursor-pointer">{{ __('corrective_documents.actions.restore_line') }}</button>
                                @endif
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <h3 class="mt-6 mb-2 text-lg font-semibold text-gray-900 dark:text-white">{{ __('corrective_documents.sections.added_lines') }}</h3>
            <p class="mb-3 text-sm text-gray-600 dark:text-gray-400">{{ __('corrective_documents.hints.added_lines') }}</p>
            @error('addedLines')
            <p class="mb-3 text-sm text-red-600">{{ $message }}</p>
            @enderror
            <div class="space-y-3">
                @foreach($addedLines as $index => $line)
                <div wire:key="added-{{ $index }}" class="grid grid-cols-2 md:grid-cols-12 gap-3 items-start">
                    <div class="col-span-2 md:col-span-4">
                        <input type="text" wire:model.blur="addedLines.{{ $index }}.name" aria-label="{{ __('corrective_documents.fields.item_name') }}"
                            placeholder="{{ __('corrective_documents.fields.item_name') }}"
                            class="form-input w-full rounded-sm border-blue-100 px-3 py-2 bg-blue-50 dark:bg-gray-700 dark:text-gray-200 dark:border-gray-600">
                        @error('addedLines.' . $index . '.name')
                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                        @enderror
                    </div>
                    <div class="md:col-span-2">
                        <input type="text" inputmode="decimal" wire:model.live.blur="addedLines.{{ $index }}.quantity" aria-label="{{ __('corrective_documents.fields.item_quantity') }}"
                            class="form-input w-full rounded-sm border-blue-100 px-3 py-2 bg-blue-50 dark:bg-gray-700 dark:text-gray-200 dark:border-gray-600">
                        @error('addedLines.' . $index . '.quantity')
                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                        @enderror
                    </div>
                    <div class="md:col-span-2">
                        <select wire:model="addedLines.{{ $index }}.unit" aria-label="{{ __('corrective_documents.fields.item_unit') }}"
                            class="form-input w-full rounded-sm border-blue-100 px-3 py-2 bg-blue-50 dark:bg-gray-700 dark:text-gray-200 dark:border-gray-600">
                            @foreach($units as $unit)
                            <option value="{{ $unit->value }}">{{ __('invoices.units.' . $unit->value) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="md:col-span-2">
                        <input type="text" inputmode="decimal" wire:model.live.blur="addedLines.{{ $index }}.price" aria-label="{{ __('corrective_documents.fields.item_price') }}"
                            class="form-input w-full rounded-sm border-blue-100 px-3 py-2 bg-blue-50 dark:bg-gray-700 dark:text-gray-200 dark:border-gray-600">
                        @error('addedLines.' . $index . '.price')
                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                        @enderror
                    </div>
                    <div class="md:col-span-1">
                        @if($vatPayer)
                        <select wire:model.live="addedLines.{{ $index }}.tax_rate" aria-label="{{ __('corrective_documents.fields.item_tax_rate') }}"
                            class="form-input w-full rounded-sm border-blue-100 px-2 py-2 bg-blue-50 dark:bg-gray-700 dark:text-gray-200 dark:border-gray-600">
                            <option value="0">0%</option>
                            @foreach($form->taxRates as $rate)
                            <option value="{{ $rate }}">{{ $rate }}%</option>
                            @endforeach
                        </select>
                        @error('addedLines.' . $index . '.tax_rate')
                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                        @enderror
                        @endif
                    </div>
                    <div class="md:col-span-1 text-right">
                        <button type="button" wire:click="removeLine({{ $index }})" aria-label="{{ __('corrective_documents.actions.remove_line') }}"
                            class="px-3 py-2 text-rose-700 dark:text-rose-300 cursor-pointer"><i class="fas fa-trash"></i></button>
                    </div>
                </div>
                @endforeach
            </div>
            <button type="button" wire:click="addLine"
                class="mt-4 px-4 py-2 text-sm border border-gray-300 dark:border-gray-500 rounded-md text-gray-700 dark:text-gray-200 hover:bg-gray-200 dark:hover:bg-gray-700 cursor-pointer">
                <i class="fas fa-plus mr-1"></i>{{ __('corrective_documents.actions.add_line') }}
            </button>

            <dl class="mt-6 grid grid-cols-1 sm:grid-cols-3 gap-4 text-gray-900 dark:text-white">
                <div>
                    <dt class="text-sm text-gray-600 dark:text-gray-400">{{ __('corrective_documents.fields.original_total') }}</dt>
                    <dd class="text-lg font-semibold">{{ $presenter->money($form->state->total, $locale) }}</dd>
                </div>
                <div>
                    <dt class="text-sm text-gray-600 dark:text-gray-400">{{ __('corrective_documents.fields.difference') }}</dt>
                    <dd class="text-lg font-semibold">{{ $difference === null ? '–' : $presenter->money($difference, $locale) }}</dd>
                </div>
                <div>
                    <dt class="text-sm text-gray-600 dark:text-gray-400">{{ __('corrective_documents.fields.new_total') }}</dt>
                    <dd class="text-lg font-semibold">{{ $newTotal === null ? '–' : $presenter->money($newTotal, $locale) }}</dd>
                </div>
            </dl>
        </x-form.card>

        <x-form.actions
            :cancel-href="route('frontend.invoice.show', ['locale' => $locale, 'id' => $form->invoice->id->value])"
            :cancel-label="__('general.actions.cancel')"
            :submit-label="__('general.actions.save')" />
    </form>
</div>
