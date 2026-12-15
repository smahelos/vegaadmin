@use('App\Application\ReceivedDocument\Commands\CreateReceivedDocumentCategory')
@use('App\Application\ReceivedDocument\Commands\RemoveReceivedDocumentCategory')
@use('App\Application\ReceivedDocument\Commands\RestoreReceivedDocumentCategory')
@use('App\Application\ReceivedDocument\Commands\UpdateReceivedDocumentCategory')
<div>
    <x-form.card class="mb-8">
        <x-archive-switch class="mb-4" :archived="$archived" :active-label="__('received_documents.categories.filters.active')"
            :archived-label="__('received_documents.categories.filters.archived')" />

        <x-status-messages :error="$errorMessage" :success="$successMessage" />

        @if (! $archived)
            @allowed(CreateReceivedDocumentCategory::class)
                <form wire:submit="create" class="pb-5 flex flex-col md:flex-row gap-2 md:items-start border-b-1 border-gray-200 dark:border-gray-700">
                    <x-form.input class="md:w-96" model="name" :label="__('received_documents.categories.fields.name')" required
                        maxlength="255" :placeholder="__('received_documents.categories.placeholders.name')" />
                    <button type="submit" wire:loading.attr="disabled"
                        class="min-h-10 border-3 border-[#490BF4] hover:border-indigo-500 md:mt-8 px-4 py-2 bg-[#490BF4] hover:bg-indigo-500 rounded-sm text-white text-sm font-bold cursor-pointer">
                        <i class="fas fa-plus mr-2"></i>{{ __('received_documents.categories.actions.create') }}
                    </button>
                </form>
            @endallowed
        @endif

        @if ($categories->total() === 0)
            <p class="pt-4 text-sm text-gray-500 dark:text-gray-400">
                @if ($archived)
                    {{ __('received_documents.categories.messages.none_archived') }}
                @else
                    {{ __('received_documents.categories.messages.none') }}
                @endif
            </p>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                    <thead>
                        <tr>
                            <x-sort-header key="name" :label="__('received_documents.categories.fields.name')" :order-by="$orderBy"
                                :order-asc="$orderAsc" />
                            <th scope="col" class="px-6 py-3 text-right text-xs font-bold text-green-600 uppercase tracking-wider">
                                {{ __('general.actions.actions') }}
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                        @foreach ($categories as $category)
                            <tr wire:key="category-{{ $category->id->value }}">
                                @if ($editingId === $category->id->value)
                                    <td colspan="2" class="px-6 py-4">
                                        <form wire:submit="save" class="flex flex-col md:flex-row gap-2 md:items-start">
                                            <x-form.input class="md:w-96" model="editName" :label="__('received_documents.categories.fields.name')"
                                                required maxlength="255" />
                                            <div class="md:mt-8 flex gap-2">
                                                <button type="submit" wire:loading.attr="disabled"
                                                    class="min-h-10 border-3 border-[#490BF4] hover:border-indigo-500 px-4 py-2 bg-[#490BF4] hover:bg-indigo-500 rounded-sm text-white text-sm font-bold cursor-pointer">
                                                    {{ __('general.actions.save') }}
                                                </button>
                                                <button type="button" wire:click="cancel"
                                                    class="min-h-10 border-3 border-gray-200 dark:border-gray-700 hover:border-gray-700 dark:hover:border-gray-500 px-4 py-2 bg-gray-200 dark:bg-gray-700 hover:bg-gray-500 rounded-sm text-gray-700 dark:text-gray-200 text-sm font-medium cursor-pointer">
                                                    {{ __('general.actions.cancel') }}
                                                </button>
                                            </div>
                                        </form>
                                    </td>
                                @else
                                    <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900 dark:text-white">
                                        {{ $category->name }}
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                                        @if ($category->isArchived())
                                            @allowed(RestoreReceivedDocumentCategory::class)
                                                <x-row-action icon="fa-undo" tone="emerald" :label="__('received_documents.categories.actions.restore')"
                                                    wire:click="restore({{ $category->id->value }})" />
                                            @endallowed
                                        @else
                                            @allowed(UpdateReceivedDocumentCategory::class)
                                                <x-row-action icon="fa-pencil-alt" tone="yellow" :label="__('received_documents.categories.actions.rename')"
                                                    wire:click="edit({{ $category->id->value }})" />
                                            @endallowed
                                            @allowed(RemoveReceivedDocumentCategory::class)
                                                <x-row-action icon="fa-trash" tone="orange" :label="__('received_documents.categories.actions.remove')"
                                                    wire:click="confirmRemove({{ $category->id->value }})" />
                                            @endallowed
                                        @endif
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="mt-4">
                {{ $categories->links() }}
            </div>
        @endif
    </x-form.card>

    @if ($removingName !== null)
        <x-dialog :title="__('received_documents.categories.titles.remove')"
            :description="__('received_documents.categories.messages.remove_confirm', ['name' => $removingName])" close="cancelRemove">
            <x-dialog-actions close="cancelRemove" :label="__('received_documents.categories.actions.remove')" action="remove"
                variant="archive" />
        </x-dialog>
    @endif
</div>
