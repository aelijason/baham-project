@props(['results', 'label'])

<nav {{ $attributes->class('profile-search-pagination') }} aria-label="{{ $label }}">
    @if($results->onFirstPage())<span class="is-disabled" aria-disabled="true" aria-label="{{ __('discovery.previous') }}">&lsaquo;</span>@else<a href="{{ $results->previousPageUrl() }}" aria-label="{{ __('discovery.previous') }}">&lsaquo;</a>@endif
    @php($pageWindow = Illuminate\Pagination\UrlWindow::make($results->onEachSide(2)))
    @php($lastDisplayedPage = null)
    @foreach(['first', 'slider', 'last'] as $windowName)
        @foreach(($pageWindow[$windowName] ?? []) as $pageNumber => $url)
            @if($lastDisplayedPage !== null && $pageNumber > $lastDisplayedPage + 1)<span class="pagination-ellipsis" aria-hidden="true">&hellip;</span>@endif
            @if($pageNumber === $results->currentPage())<span class="is-current" aria-current="page" aria-label="{{ __('discovery.page', ['current' => $pageNumber, 'last' => $results->lastPage()]) }}">{{ $pageNumber }}</span>@else<a href="{{ $url }}" aria-label="{{ __('discovery.page', ['current' => $pageNumber, 'last' => $results->lastPage()]) }}">{{ $pageNumber }}</a>@endif
            @php($lastDisplayedPage = $pageNumber)
        @endforeach
    @endforeach
    @if($results->hasMorePages())<a href="{{ $results->nextPageUrl() }}" aria-label="{{ __('discovery.next') }}">&rsaquo;</a>@else<span class="is-disabled" aria-disabled="true" aria-label="{{ __('discovery.next') }}">&rsaquo;</span>@endif
</nav>
