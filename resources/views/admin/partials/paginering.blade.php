{{-- Bladeren door een lijst. Nodig: $lijst --}}
<nav class="pagination" aria-label="Pagina's">
    @if($lijst->onFirstPage())
        <span>Vorige</span>
    @else
        <a href="{{ $lijst->previousPageUrl() }}" rel="prev">Vorige</a>
    @endif
    @foreach($lijst->getUrlRange(1, $lijst->lastPage()) as $page => $url)
        @if($page == $lijst->currentPage())
            <span class="current" aria-current="page">{{ $page }}</span>
        @else
            <a href="{{ $url }}">{{ $page }}</a>
        @endif
    @endforeach
    @if($lijst->hasMorePages())
        <a href="{{ $lijst->nextPageUrl() }}" rel="next">Volgende</a>
    @else
        <span>Volgende</span>
    @endif
</nav>
