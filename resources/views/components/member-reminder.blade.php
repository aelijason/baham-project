@props(['title', 'href', 'action', 'icon' => 'bell'])

<aside {{ $attributes->class(['member-reminder']) }} aria-label="{{ $title }}">
    <span class="member-reminder__icon"><x-profile-icon :name="$icon" /></span>
    <div class="member-reminder__content">
        <strong>{{ $title }}</strong>
        <p>{{ $slot }}</p>
    </div>
    <x-button variant="secondary" size="sm" :href="$href" class="member-reminder__action">
        {{ $action }} <span data-direction="forward"><x-profile-icon name="arrow-right" /></span>
    </x-button>
</aside>
