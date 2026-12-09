@if($page->hasPages())
<nav class="ka-pager" aria-label="Paginación"><div>@if($page->previousPageUrl())<a href="{{ $page->previousPageUrl() }}">← Anterior</a>@endif</div><span>{{ $page->firstItem() }}–{{ $page->lastItem() }} de {{ $page->total() }} · página {{ $page->currentPage() }} de {{ $page->lastPage() }}</span><div>@if($page->nextPageUrl())<a href="{{ $page->nextPageUrl() }}">Siguiente →</a>@endif</div></nav>
@endif
