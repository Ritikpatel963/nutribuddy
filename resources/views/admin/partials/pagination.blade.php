@props([
    'items',
])

@if ($items instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator && $items->total() > 0)
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-20 pt-16 border-top">
        <span class="text-sm text-secondary-light">
            Showing {{ $items->firstItem() }}–{{ $items->lastItem() }} of {{ number_format($items->total()) }}
        </span>
        <div>
            {{ $items->links() }}
        </div>
    </div>
@elseif ($items instanceof \Illuminate\Contracts\Pagination\Paginator && $items->hasPages())
    <div class="mt-20 pt-16 border-top">
        {{ $items->links() }}
    </div>
@endif
