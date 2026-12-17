@props(['compact' => false])
<aside class="registration-aside {{ $compact ? 'registration-aside--compact' : '' }}" @if($compact) aria-label="{{ __('account.login_benefits') }}" @else aria-labelledby="registration-welcome-heading" @endif>
    <svg class="registration-arch-definition" aria-hidden="true" focusable="false"><defs><clipPath id="registration-arch" clipPathUnits="objectBoundingBox"><path d="M0,1V.34C0,.28 .04,.24 .13,.22C.13,.12 .27,.095 .38,.065C.44,.048 .48,.025 .5,0C.52,.025 .56,.048 .62,.065C.73,.095 .87,.12 .87,.22C.96,.24 1,.28 1,.34V1Z"/></clipPath></defs></svg>
    <div class="registration-portrait-frame">
        <div class="registration-portrait">
            <img src="{{ asset('images/homepage/hero.webp') }}" alt="{{ __('account.registration_photo_alt') }}" width="1254" height="1254" fetchpriority="high">
        </div>
    </div>
    @if($compact)
        <ul class="registration-benefits login-benefits">
            <li><x-home-icon name="shield" /><span>{{ __('account.verified_profiles') }}</span></li>
            <li><x-home-icon name="lock" /><span>{{ __('account.privacy_discretion') }}</span></li>
            <li><x-home-icon name="people" /><span>{{ __('account.serious_matches') }}</span></li>
        </ul>
    @else
    <div class="registration-welcome-card">
        <h2 id="registration-welcome-heading">{{ __('account.start_your') }}<br><span>{{ __('account.baham') }}</span> {{ __('account.journey') }}</h2>
        <p>{{ __('account.journey_description') }}</p>
        <ul class="registration-benefits">
            <li><x-home-icon name="shield" /><span>{{ __('account.thoughtful_introductions') }}</span></li>
            <li><x-home-icon name="lock" /><span>{{ __('account.privacy_discretion') }}</span></li>
            <li><x-home-icon name="people" /><span>{{ __('account.family_oriented') }}</span></li>
        </ul>
    </div>
    <svg class="registration-botanical" viewBox="0 0 130 260" fill="none" aria-hidden="true" focusable="false">
        <g stroke="#c79836" stroke-width="1.5" stroke-linecap="round"><path d="M32 250C66 194 15 138 46 76M36 227C75 191 87 145 100 117M44 185C15 153 11 118 16 92M50 135C78 109 80 75 74 51"/></g>
        <g fill="#d8b66a"><path d="M40 223C11 218 9 200 12 189C32 191 42 206 40 223ZM51 199C72 196 82 180 80 170C61 171 50 181 51 199ZM41 165C15 161 13 146 15 135C32 137 42 148 41 165ZM38 128C58 119 61 106 58 95C42 101 36 114 38 128ZM77 157C96 157 108 145 108 132C90 130 79 142 77 157ZM78 98C96 90 99 77 94 64C80 71 75 85 78 98ZM44 89C23 81 22 66 26 55C43 61 48 74 44 89Z"/></g>
        <g fill="#fffdf4" stroke="#ead6a6" stroke-width="1">
            <ellipse cx="31" cy="61" rx="10" ry="18" transform="rotate(-32 31 61)"/><ellipse cx="44" cy="57" rx="10" ry="18" transform="rotate(20 44 57)"/><ellipse cx="50" cy="72" rx="17" ry="10" transform="rotate(28 50 72)"/><ellipse cx="31" cy="77" rx="17" ry="10" transform="rotate(-18 31 77)"/>
            <ellipse cx="84" cy="105" rx="8" ry="14" transform="rotate(-30 84 105)"/><ellipse cx="96" cy="104" rx="8" ry="14" transform="rotate(28 96 104)"/><ellipse cx="99" cy="117" rx="13" ry="8"/><ellipse cx="81" cy="119" rx="13" ry="8" transform="rotate(-20 81 119)"/>
            <ellipse cx="23" cy="190" rx="8" ry="14" transform="rotate(-30 23 190)"/><ellipse cx="34" cy="189" rx="8" ry="14" transform="rotate(28 34 189)"/><ellipse cx="39" cy="201" rx="14" ry="8"/><ellipse cx="23" cy="205" rx="14" ry="8" transform="rotate(-20 23 205)"/>
        </g>
        <g fill="#c8962d"><circle cx="40" cy="69" r="4"/><circle cx="90" cy="113" r="3"/><circle cx="30" cy="198" r="3"/></g>
    </svg>
    @endif
</aside>
