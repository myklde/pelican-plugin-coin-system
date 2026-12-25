@if ($paginator->hasPages())
    <nav role="navigation" aria-label="Pagination" style="display:flex;align-items:center;gap:.75rem;font-size:.85rem;">
        @if ($paginator->onFirstPage())
            <span style="opacity:.5;">Previous</span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}" rel="prev" style="text-decoration:underline;">Previous</a>
        @endif

        <span>Page {{ $paginator->currentPage() }} of {{ $paginator->lastPage() }}</span>

        @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" rel="next" style="text-decoration:underline;">Next</a>
        @else
            <span style="opacity:.5;">Next</span>
        @endif
    </nav>
@endif
