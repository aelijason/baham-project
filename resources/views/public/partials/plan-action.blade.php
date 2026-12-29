{{-- Call to action for one membership plan on the public site. Prices come from MembershipCatalog; checkout re-prices on the server. --}}
@php($viewer = auth()->user())
@php($planName = __('member_membership.'.$plan))
@if(! \App\Modules\Billing\ManualPayments::available())
    <span class="plan-status">Not available for purchase yet</span>
@elseif($plan === 'free')
    @guest<x-button variant="outline-gold" :size="$size ?? 'md'" :href="route('register')">Join free</x-button>@else<span class="plan-status">Included with every account</span>@endguest
@elseif(! $viewer)
    <x-button variant="gold" :size="$size ?? 'md'" :href="route('register')" aria-label="Join Baham to choose {{ $planName }}">Join to choose {{ $planName }} <span data-direction="forward" aria-hidden="true">→</span></x-button>
@elseif($viewer->role === \App\Modules\Identity\Enums\Role::Member)
    <x-button variant="gold" :size="$size ?? 'md'" :href="route('member.payments.checkout', ['plan' => $plan])">Choose {{ $planName }} <span data-direction="forward" aria-hidden="true">→</span></x-button>
@endif
