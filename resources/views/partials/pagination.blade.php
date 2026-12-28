@if ($paginator->hasPages())
    <nav class="pagination" aria-label="Paginación">
        <span class="muted">Mostrando {{ $paginator->firstItem() }} a {{ $paginator->lastItem() }} de {{ $paginator->total() }}</span>
        <div class="actions">
            @if ($paginator->onFirstPage())
                <span class="btn btn-secondary disabled">Anterior</span>
            @else
                <a class="btn btn-secondary" href="{{ $paginator->previousPageUrl() }}" rel="prev">Anterior</a>
            @endif

            <span>Página {{ $paginator->currentPage() }} de {{ $paginator->lastPage() }}</span>

            @if ($paginator->hasMorePages())
                <a class="btn btn-secondary" href="{{ $paginator->nextPageUrl() }}" rel="next">Siguiente</a>
            @else
                <span class="btn btn-secondary disabled">Siguiente</span>
            @endif
        </div>
    </nav>
@endif
