@extends('layouts.app')
@section('title', 'Admin search — Baham')
@section('content')
<x-admin-shell :title="$provider->label()" description="Authorized search results">
    <section class="member-card admin-search-full">
        <p>Search: <strong>{{ $term }}</strong></p>
        <ul>
            @forelse($items as $item)<li><a href="{{ $item['url'] }}"><strong>{{ $item['title'] }}</strong>@if($item['detail'])<small>{{ $item['detail'] }}</small>@endif</a></li>@empty<li>No results found.</li>@endforelse
        </ul>
        <div class="admin-search-pagination">
            @foreach(['Previous' => $page - 1, 'Next' => $page + 1] as $label => $target)
                @if(($label === 'Previous' && $page > 1) || ($label === 'Next' && $more))
                    <form method="POST" action="{{ route('admin.global-search.results') }}">@csrf<input type="hidden" name="q" value="{{ $term }}"><input type="hidden" name="category" value="{{ $provider->key() }}"><input type="hidden" name="page" value="{{ $target }}"><x-button variant="secondary" type="submit">{{ $label }}</x-button></form>
                @endif
            @endforeach
        </div>
    </section>
</x-admin-shell>
@endsection
