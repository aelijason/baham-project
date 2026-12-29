<?php

namespace App\Providers;

use App\Modules\Billing\ManualPayments;
use App\Modules\Discovery\SyntheticConversationPolicy;
use App\Modules\Discovery\SyntheticDiscoveryPolicy;
use App\Modules\Discovery\SyntheticInteractionPolicy;
use App\Modules\Identity\Policies\AdminWorkspacePolicy;
use App\Modules\Identity\Policies\MemberSettingsPolicy;
use App\Modules\Identity\Policies\PrivilegedAccountPolicy;
use App\Modules\Identity\Policies\WorkspacePolicy;
use App\Modules\Payments\Contracts\SandboxPaymentProvider;
use App\Modules\Payments\Contracts\SandboxWebhookVerifier;
use App\Modules\Payments\DisabledSandboxProvider;
use App\Modules\Payments\DisabledSandboxWebhookVerifier;
use App\Modules\Profiles\Policies\MemberPhotoPolicy;
use App\Modules\Profiles\Policies\ProfilePolicy;
use App\Modules\Verification\Policies\IdentityVerificationPolicy;
use App\Modules\Verification\Policies\ImagePrototypePolicy;
use App\Modules\Verification\Policies\SyntheticVerificationPolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(SandboxPaymentProvider::class, DisabledSandboxProvider::class);
        $this->app->bind(SandboxWebhookVerifier::class, DisabledSandboxWebhookVerifier::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('member-mfa', fn (Request $request) => [Limit::perMinute(5)->by('mfa:'.($request->user()?->id ?? $request->session()->get('mfa_pending.id', $request->ip()))), Limit::perHour(30)->by('mfa-hour:'.($request->user()?->id ?? $request->session()->get('mfa_pending.id', $request->ip()))), Limit::perMinute(20)->by('mfa-ip:'.$request->ip())]);
        RateLimiter::for('synthetic-report', fn (Request $request) => Limit::perMinute(10)->by('synthetic-report:'.($request->user()?->id ?? $request->ip())));
        RateLimiter::for('profile-search', fn (Request $request) => $request->boolean('preview_count')
            ? Limit::perMinute(30)->by('profile-search-preview:'.($request->user()?->id ?? $request->ip()))
            : Limit::perMinute(60)->by('profile-search-page:'.($request->user()?->id ?? $request->ip())));
        Gate::define('access-workspace', [WorkspacePolicy::class, 'access']);
        Gate::define('provision-privileged-account', [PrivilegedAccountPolicy::class, 'provision']);
        Gate::define('manage-profile', [ProfilePolicy::class, 'manage']);
        Gate::define('manage-member-photo', [MemberPhotoPolicy::class, 'manage']);
        Gate::define('manage-member-settings', [MemberSettingsPolicy::class, 'manage']);
        Gate::define('access-admin-workspace', [AdminWorkspacePolicy::class, 'access']);
        Gate::define('view-admin-member', [AdminWorkspacePolicy::class, 'viewMember']);
        Gate::define('use-manual-payments', fn ($user) => ManualPayments::memberMayPay($user));
        Gate::define('review-manual-payments', fn ($user) => ManualPayments::adminMayReview($user));
        Gate::define('submit-synthetic-verification', [SyntheticVerificationPolicy::class, 'submit']);
        Gate::define('review-synthetic-verification', [SyntheticVerificationPolicy::class, 'review']);
        Gate::define('submit-image-prototype', [ImagePrototypePolicy::class, 'submit']);
        Gate::define('review-image-prototype', [ImagePrototypePolicy::class, 'review']);
        Gate::define('submit-identity-verification', [IdentityVerificationPolicy::class, 'submit']);
        Gate::define('review-identity-verification', [IdentityVerificationPolicy::class, 'review']);
        Gate::define('view-synthetic-discovery', [SyntheticDiscoveryPolicy::class, 'view']);
        Gate::define('interact-synthetic-discovery', [SyntheticInteractionPolicy::class, 'access']);
        Gate::define('access-synthetic-conversation', [SyntheticConversationPolicy::class, 'access']);
    }
}
