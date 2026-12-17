@props(['name'])
<svg class="home-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    @switch($name)
        @case('search') <circle cx="10.5" cy="10.5" r="7"/><path d="m16 16 5 5"/> @break
        @case('shield') <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z"/><path d="m9 12 2 2 4-4"/> @break
        @case('lock') <rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3m-4 4v3"/> @break
        @case('heart') <path d="M20.8 4.8a5.5 5.5 0 0 0-7.8 0l-1 1-1-1a5.5 5.5 0 0 0-7.8 7.8L12 21l8.8-8.4a5.5 5.5 0 0 0 0-7.8Z"/> @break
        @case('people') <circle cx="12" cy="8" r="3"/><path d="M5 21v-2a7 7 0 0 1 14 0v2M5 8a3 3 0 0 0 0 5m14-5a3 3 0 0 1 0 5M2 20v-1a4 4 0 0 1 2-3m18 4v-1a4 4 0 0 0-2-3"/> @break
        @case('person') <circle cx="9" cy="7" r="4"/><path d="M2 21v-2a7 7 0 0 1 14 0v2m3-11v6m-3-3h6"/> @break
        @case('chat') <path d="M21 11a8 8 0 0 1-8 8H8l-4 3v-5a8 8 0 1 1 17-6Z"/><path d="M8 11h.01M12 11h.01M16 11h.01"/> @break
        @case('play') <circle cx="12" cy="12" r="9"/><path d="m10 8 6 4-6 4V8Z"/> @break
        @case('handshake') <path d="m2 12 4-4 4 1 2-2 5 1 5 4-3 4-2-1-3 3-2-1-2 1-3-3-2 1-3-4Z"/><path d="m9 10 3-2 3 2c1 .7 2 .6 3 0M7 15l2 2m1-3 3 3m-1-5 4 4"/> @break
        @case('globe') <circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2c3 3 4 6 4 10s-1 7-4 10c-3-3-4-6-4-10s1-7 4-10ZM4 7h16M4 17h16"/> @break
    @endswitch
</svg>
