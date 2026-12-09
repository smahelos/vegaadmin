<div>
    <button type="button" wire:click="show"
        class="px-4 py-2 bg-emerald-600 text-white rounded-md hover:bg-emerald-700 cursor-pointer">
        <i class="fas fa-stamp mr-1"></i>{{ __('corrective_documents.actions.issue') }}
    </button>

    @if($open && $form !== null)
    <x-dialog :title="__('corrective_documents.titles.issue')" :description="__('corrective_documents.hints.issue')" close="close">
        <form wire:submit="issue" class="space-y-4">
            <p class="text-gray-900 dark:text-white">
                {{ __('corrective_documents.fields.difference') }}:
                <strong>{{ $presenter->money($form->difference, $locale) }}</strong>
            </p>
            @if($form->cancelsInvoice)
            <p class="p-3 rounded-md bg-rose-50 text-rose-800 dark:bg-rose-950/40 dark:text-rose-200 text-sm whitespace-normal">
                {{ __('corrective_documents.messages.cancels_invoice') }}
            </p>
            @endif

            <div>
                <label for="issue-correction-number" class="block text-base font-medium text-gray-900 dark:text-white mb-2">
                    {{ __('corrective_documents.fields.number') }} <span class="text-red-500">*</span>
                </label>
                <input type="text" id="issue-correction-number" wire:model="number" required
                    class="form-input block w-full rounded-sm border-blue-100 focus:border-indigo-600 focus:ring-indigo-600 text-base px-4 py-2 bg-blue-50 dark:bg-gray-700 dark:text-gray-200 dark:border-gray-600">
                @error('number')
                <p class="mt-2 text-sm text-red-600 whitespace-normal">{{ $message }}</p>
                @enderror
            </div>
            <div>
                <label for="issue-correction-date" class="block text-base font-medium text-gray-900 dark:text-white mb-2">
                    {{ __('corrective_documents.fields.issue_date') }} <span class="text-red-500">*</span>
                </label>
                <input type="date" id="issue-correction-date" wire:model.live="issueDate" required
                    class="form-input block w-full rounded-sm border-blue-100 focus:border-indigo-600 focus:ring-indigo-600 text-base px-4 py-2 bg-blue-50 dark:bg-gray-700 dark:text-gray-200 dark:border-gray-600">
                @error('issueDate')
                <p class="mt-2 text-sm text-red-600 whitespace-normal">{{ $message }}</p>
                @enderror
            </div>
            <div>
                <label for="issue-correction-day" class="block text-base font-medium text-gray-900 dark:text-white mb-2">
                    {{ __('corrective_documents.fields.correction_date') }}
                </label>
                <input type="date" id="issue-correction-day" wire:model.live="correctionDate"
                    class="form-input block w-full rounded-sm border-blue-100 focus:border-indigo-600 focus:ring-indigo-600 text-base px-4 py-2 bg-blue-50 dark:bg-gray-700 dark:text-gray-200 dark:border-gray-600">
                <p class="mt-2 text-xs text-gray-500 dark:text-gray-400 whitespace-normal">{{ __('corrective_documents.hints.correction_date') }}</p>
                @error('correctionDate')
                <p class="mt-2 text-sm text-red-600 whitespace-normal">{{ $message }}</p>
                @enderror
            </div>
            @if($deadline !== null)
            <p class="text-sm text-gray-900 dark:text-white whitespace-normal" data-test="delivery-deadline">
                {{ __('corrective_documents.hints.delivery_deadline', ['date' => $presenter->date($deadline, $locale)]) }}
            </p>
            @endif

            <div class="flex justify-end gap-3 pt-2">
                <button type="button" wire:click="close"
                    class="px-4 py-2 text-gray-600 dark:text-gray-400 border border-gray-300 dark:border-gray-500 rounded-md hover:bg-gray-200 dark:hover:bg-gray-700 cursor-pointer">
                    {{ __('general.actions.cancel') }}
                </button>
                <button type="submit" wire:loading.attr="disabled"
                    class="px-4 py-2 bg-emerald-600 text-white rounded-md hover:bg-emerald-700 cursor-pointer">
                    {{ __('corrective_documents.actions.issue') }}
                </button>
            </div>
        </form>
    </x-dialog>
    @endif
</div>
