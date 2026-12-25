@if ($rows->hasPages())
    <nav class="tier-pager" aria-label="ページ送り">
        @if ($rows->onFirstPage())<span>前へ</span>@else<a href="{{ $rows->previousPageUrl() }}" rel="prev">前へ</a>@endif
        <b>{{ $rows->currentPage() }} / {{ $rows->lastPage() }}</b>
        @if ($rows->hasMorePages())<a href="{{ $rows->nextPageUrl() }}" rel="next">次へ</a>@else<span>次へ</span>@endif
    </nav>
@endif
