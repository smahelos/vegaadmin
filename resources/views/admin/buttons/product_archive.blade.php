@use('App\Application\Product\Commands\ArchiveProduct')
@use('App\Application\Product\Commands\RestoreProduct')
@if ($entry->archived_at === null)
    @allowed(ArchiveProduct::class)
        <form method="POST" action="{{ route('admin.products.archive', ['id' => $entry->getKey()]) }}" class="d-inline">
            @csrf
            <button type="submit" class="btn btn-sm btn-link" title="{{ __('products.actions.archive') }}">
                <i class="la la-archive"></i> {{ __('products.actions.archive') }}
            </button>
        </form>
    @endallowed
@else
    @allowed(RestoreProduct::class)
        <form method="POST" action="{{ route('admin.products.restore', ['id' => $entry->getKey()]) }}" class="d-inline">
            @csrf
            <button type="submit" class="btn btn-sm btn-link" title="{{ __('products.actions.restore') }}">
                <i class="la la-undo"></i> {{ __('products.actions.restore') }}
            </button>
        </form>
    @endallowed
@endif
