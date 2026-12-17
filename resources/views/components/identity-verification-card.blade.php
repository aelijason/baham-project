@props(['verification' => null, 'verifiedAt' => null, 'href'])
@php
    $status = $verification?->status;
    $state = match ($status) {
        'pending', 'under_review', 'resubmission' => 'pending',
        'approved' => 'approved',
        'rejected' => 'rejected',
        'revoked' => 'revoked',
        'photos_reviewed' => 'legacy',
        default => 'not-started',
    };
    $statusLabel = match ($status) {
        'pending' => 'Pending',
        'under_review' => 'Under review',
        'approved' => 'Approved',
        'resubmission' => 'Resubmission required',
        'rejected' => 'Rejected',
        'revoked' => 'Revoked',
        'photos_reviewed' => 'Photos reviewed (legacy)',
        default => 'Not started',
    };
@endphp
<section {{ $attributes->class(['member-identity-verification-card', 'member-identity-verification-card--'.$state, 'member-card']) }} aria-labelledby="identity-verification-title">
    <div class="identity-verification-icon" aria-hidden="true">
        <svg viewBox="0 0 64 64" fill="none" focusable="false">
            <path class="identity-icon-shield" d="m32 6 22 9v17c0 15-9 25-22 31C19 57 10 47 10 32V15l22-9Z" />
            @switch($state)
                @case('approved')
                    <path class="identity-icon-detail" d="m21 32 7 7 15-16" />
                    @break
                @case('pending')
                    <circle class="identity-icon-detail" cx="32" cy="31" r="11" />
                    <path class="identity-icon-detail" d="M32 24v8l6 4" />
                    @break
                @case('rejected')
                    <path class="identity-icon-detail" d="M32 19 45 42H19l13-23Z" />
                    <path class="identity-icon-detail" d="M32 27v7m0 4h.01" />
                    @break
                @case('revoked')
                    <path class="identity-icon-detail" d="m24 25 16 16m0-16L24 41" />
                    @break
                @default
                    <circle class="identity-icon-detail" cx="32" cy="24" r="6" />
                    <path class="identity-icon-detail" d="M20 45c1-8 5-12 12-12s11 4 12 12" />
            @endswitch
        </svg>
    </div>
    <span class="identity-verification-divider" aria-hidden="true"></span>
    <div class="identity-verification-copy">
        <h2 id="identity-verification-title">Identity verification</h2>
        <p class="identity-verification-status">{{ $statusLabel }}</p>
        <x-review-badge :verification="$verification" :verified-at="$verifiedAt" />
        <a class="identity-verification-link baham-interactive" href="{{ $href }}"><span>View verification</span><x-registration-icon name="arrow" data-direction="forward" /></a>
    </div>
</section>
