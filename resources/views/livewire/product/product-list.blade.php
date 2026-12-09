@use('App\Application\Product\Commands\ArchiveProduct')
@use('App\Application\Product\Commands\CreateProduct')
@use('App\Application\Product\Commands\RestoreProduct')
@use('App\Application\Product\Commands\UpdateProduct')
@use('App\Domain\User\Enums\LimitedEntity')
{{-- The usage renders with the list, so archiving or restoring a row updates it --}}
<div>
<div class="mb-6">
    <x-entity-usage :entity="LimitedEntity::PRODUCT" />
</div>
<x-form.card class="mb-8">
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 mb-4">
        <div class="flex gap-2">
            <button type="button" wire:click="showArchived(false)"
                @class([
                    'px-4 py-2 rounded-sm text-sm font-semibold transition-colors duration-200',
                    'bg-[#490BF4] text-white' => ! $archived,
                    'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-200 hover:bg-[#490BF4] hover:text-white hover:cursor-pointer' => $archived,
                ])>
                {{ __('products.filters.active') }}
            </button>
            <button type="button" wire:click="showArchived(true)"
                @class([
                    'px-4 py-2 rounded-sm text-sm font-semibold transition-colors duration-200',
                    'bg-[#490BF4] text-white' => $archived,
                    'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-200 hover:bg-[#490BF4] hover:text-white hover:cursor-pointer' => ! $archived,
                ])>
                {{ __('products.filters.archived') }}
            </button>
        </div>
        <div class="flex gap-2">
            <input type="search" wire:model.live.debounce.300ms="search" placeholder="{{ __('products.actions.search') }}"
                aria-label="{{ __('products.actions.search') }}"
                class="form-input w-full md:w-72 rounded-sm border-blue-100 bg-blue-50 px-4 py-2 text-base dark:bg-gray-700 dark:text-gray-200 dark:border-gray-600">
            @if ($search !== '')
                <x-icon-button icon="fa-filter-circle-xmark" :label="__('products.actions.reset_filters')"
                    wire:click="resetFilters" tone="red" />
            @endif
        </div>
    </div>

    <x-status-messages :error="$errorMessage" :success="$successMessage" />

    @if($products->total() > 0)
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
            <thead class="">
                <tr>
                    <x-sort-header key="name" :label="__('products.fields.name')" :order-by="$orderBy" :order-asc="$orderAsc" />
                    <x-sort-header key="price" :label="__('products.fields.price')" :order-by="$orderBy" :order-asc="$orderAsc" />
                    <x-sort-header key="tax_id" :label="__('products.fields.tax_id')" :order-by="$orderBy" :order-asc="$orderAsc" />
                    <x-sort-header key="category_id" :label="__('products.fields.category_id')" :order-by="$orderBy" :order-asc="$orderAsc" class="hidden md:table-cell" />
                    <x-sort-header key="invoices" :label="__('products.titles.invoices')" :order-by="$orderBy" :order-asc="$orderAsc" class="hidden lg:table-cell" />
                    <th scope="col"
                        class="px-6 py-3 text-right text-xs font-bold text-green-600 uppercase tracking-wider">{{
                        __('products.actions.actions') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                @foreach($products as $product)
                <tr wire:key="product-{{ $product->id }}">
                    <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900 dark:text-white">
                        <x-list-link href="{{ route('frontend.product.show', ['id' => $product->id, 'locale' => App::getLocale()]) }}"
                            title="{{ __('products.actions.view') }}">
                            {{ $product->name }}
                        </x-list-link>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400">{{ $product->price ?? '—' }}</td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400">{{ $product->tax['name'] ?? '—' }}</td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400 hidden md:table-cell">{{ $product->category['name'] ?? '—' }}</td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400 hidden lg:table-cell">{{ count($product->invoices) }}</td>
                    <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                        <x-row-action icon="fa-eye" tone="indigo" :label="__('products.actions.view')"
                            :href="route('frontend.product.show', ['id' => $product->id, 'locale' => App::getLocale()])" />
                        @allowed(UpdateProduct::class)
                            <x-row-action icon="fa-pencil-alt" tone="yellow" :label="__('products.actions.edit')"
                                :href="route('frontend.product.edit', ['id' => $product->id, 'locale' => App::getLocale()])" />
                        @endallowed
                        @if ($product->isArchived())
                            @allowed(RestoreProduct::class)
                                <x-row-action icon="fa-undo" tone="emerald" :label="__('products.actions.restore')"
                                    wire:click="restore({{ $product->id }})" />
                            @endallowed
                        @else
                            @allowed(ArchiveProduct::class)
                                <x-row-action icon="fa-archive" tone="orange" :label="__('products.actions.archive')"
                                    wire:click="askArchive({{ $product->id }})" />
                            @endallowed
                        @endif
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="mt-4">
        {{ $products->links() }}
    </div>
    @else
    <!-- Empty state message -->
    <div class="text-center py-10">
        <div class="text-gray-400 mb-3">
            <i class="fas fa-users fa-3x"></i>
        </div>
        @if ($archived)
        <h3 class="text-lg font-medium text-gray-900 dark:text-gray-200 mb-2">{{ __('products.titles.empty_archived') }}</h3>
        @else
        <h3 class="text-lg font-medium text-gray-900 dark:text-gray-200 mb-2">{{ __('products.titles.empty') }}</h3>
        <p class="text-gray-500 mb-6">{{ __('products.titles.empty_message') }}</p>
        @allowed(CreateProduct::class)
        <a href="{{ route('frontend.product.create', ['locale' => App::getLocale()]) }}"
            class="inline-flex items-center px-4 py-2 bg-indigo-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2">
            <i class="fas fa-plus mr-2"></i> {{ __('products.actions.new') }}
        </a>
        @endallowed
        @endif
    </div>
    @endif
</x-form.card>
@if ($archiving !== null)
    <x-archive-dialog :label="__('products.actions.archive')" :message="__('products.messages.confirm_archive')" />
@endif
</div>
