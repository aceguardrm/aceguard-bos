<nav class="ag-work-pages" aria-label="Pagination">
    <span>
        @if ($paginator->previousPageUrl())
            <a href="{{ $paginator->previousPageUrl() }}">Previous</a>
        @endif
    </span>
    <span>Page {{ $paginator->currentPage() }} of {{ $paginator->lastPage() }}</span>
    <span>
        @if ($paginator->nextPageUrl())
            <a href="{{ $paginator->nextPageUrl() }}">Next</a>
        @endif
    </span>
</nav>