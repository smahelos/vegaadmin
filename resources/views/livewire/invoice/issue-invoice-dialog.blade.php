@use('App\Domain\User\Enums\LimitedEntity')
<div>
    @if($invoiceId !== null)
    <x-dialog :title="__('invoices.titles.issue')" :description="__('invoices.hints.issue')" close="close">
        <form wire:submit="issue" class="space-y-4">
            <x-limit-exceeded :message="$limitMessage" />
            <x-entity-usage :entity="LimitedEntity::INVOICE" />

            <div>
                <label for="issue-number" class="block text-base font-medium text-gray-900 dark:text-white mb-2">
                    {{ __('invoices.fields.number') }} <span class="text-red-500">*</span>
                </label>
                <input type="text" id="issue-number" wire:model="number" required
                    class="form-input block w-full rounded-sm border-blue-100 focus:border-indigo-600 focus:ring-indigo-600 text-base px-4 py-2 bg-blue-50 dark:bg-gray-700 dark:text-gray-200 dark:border-gray-600">
                @error('number')
                <p class="mt-2 text-sm text-red-600 whitespace-normal">{{ $message }}</p>
                @enderror
            </div>
            <div>
                <label for="issue-date" class="block text-base font-medium text-gray-900 dark:text-white mb-2">
                    {{ __('invoices.fields.issue_date') }} <span class="text-red-500">*</span>
                </label>
                <input type="date" id="issue-date" wire:model="issueDate" required
                    class="form-input block w-full rounded-sm border-blue-100 focus:border-indigo-600 focus:ring-indigo-600 text-base px-4 py-2 bg-blue-50 dark:bg-gray-700 dark:text-gray-200 dark:border-gray-600">
                @error('issueDate')
                <p class="mt-2 text-sm text-red-600 whitespace-normal">{{ $message }}</p>
                @enderror
            </div>
            <div>
                <label for="issue-tax-point-date" class="block text-base font-medium text-gray-900 dark:text-white mb-2">
                    {{ __('invoices.fields.tax_point_date') }}
                </label>
                <input type="date" id="issue-tax-point-date" wire:model="taxPointDate"
                    class="form-input block w-full rounded-sm border-blue-100 focus:border-indigo-600 focus:ring-indigo-600 text-base px-4 py-2 bg-blue-50 dark:bg-gray-700 dark:text-gray-200 dark:border-gray-600">
                <p class="mt-2 text-xs text-gray-500 dark:text-gray-400 whitespace-normal">{{ __('invoices.hints.issue_tax_point_date') }}</p>
                @error('taxPointDate')
                <p class="mt-2 text-sm text-red-600 whitespace-normal">{{ $message }}</p>
                @enderror
            </div>

            <x-dialog-actions close="close" :label="__('invoices.actions.issue')" />
        </form>
    </x-dialog>
    @endif
</div>
