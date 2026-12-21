<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Models\AdminEmailChange;
use App\Modules\Identity\Models\AdminMfa;
use App\Modules\Identity\Support\AdminSecurityNotifications;
use App\Modules\Identity\Support\ContactPhone;
use App\Modules\Identity\Support\PasswordRules;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use PragmaRX\Google2FA\Google2FA;

class AdminSettingsController extends Controller
{
    private function sessionsAvailable(): bool
    {
        $connection = config('session.connection');

        return config('session.driver') === 'database' && ($connection === null || $connection === config('database.default'));
    }

    public function edit(Request $request)
    {
        Gate::authorize('access-admin-workspace');
        $sessionsAvailable = $this->sessionsAvailable();
        $section = $request->route('section') ?: 'personal';
        $pendingEmailChange = $section === 'personal' ? AdminEmailChange::query()->where('user_id', $request->user()->id)->first() : null;
        $emailMfaEnabled = $section === 'personal' && AdminMfa::query()->where('user_id', $request->user()->id)->whereNotNull('confirmed_at')->exists();
        $adminMfa = $section === 'security' ? AdminMfa::query()->where('user_id', $request->user()->id)->first() : null;
        $mfaQr = null;
        if ($adminMfa?->pending_secret && $adminMfa->pending_expires_at?->isFuture() && ! $adminMfa->confirmed_at && hash_equals(hash('sha256', $adminMfa->pending_secret), (string) $request->session()->get('admin_mfa_enrollment'))) {
            $uri = (new Google2FA)->getQRCodeUrl('Baham Administrator', $request->user()->email, $adminMfa->pending_secret);
            $mfaQr = 'data:image/svg+xml;base64,'.base64_encode((new Writer(new ImageRenderer(new RendererStyle(224), new SvgImageBackEnd)))->writeString($uri));
        }
        $preferences = DB::table('admin_display_preferences')->where('user_id', $request->user()->id)->first()
            ?? (object) ['timezone' => 'Asia/Karachi', 'date_format' => 'd M Y', 'time_format' => 'h:i A', 'activity_per_page' => 20];
        $sessions = $sessionsAvailable
            ? DB::table(config('session.table', 'sessions'))->where('user_id', $request->user()->id)->where('last_activity', '>=', now()->subMinutes((int) config('session.lifetime'))->timestamp)->orderByDesc('last_activity')->limit(20)->get(['id', 'user_agent', 'last_activity'])
            : collect();

        $sessions = $sessions->map(function ($session) use ($request) {
            $session->current = hash_equals($request->session()->getId(), $session->id);
            $session->reference = $this->sessionReference($request->user()->id, $session->id);
            $agent = $session->user_agent ?? '';
            $os = match (true) {
                str_contains($agent, 'Android') => 'Android',
                str_contains($agent, 'iPhone'), str_contains($agent, 'iPad') => 'iOS',
                str_contains($agent, 'Windows') => 'Windows',
                str_contains($agent, 'Mac OS') => 'macOS',
                str_contains($agent, 'Linux') => 'Linux',
                default => 'Unknown device',
            };
            $browser = match (true) {
                str_contains($agent, 'Edg/') => 'Edge',
                str_contains($agent, 'Firefox/') => 'Firefox',
                str_contains($agent, 'Chrome/') => 'Chrome',
                str_contains($agent, 'Safari/') => 'Safari',
                default => 'Unknown browser',
            };
            $session->description = $os.' · '.$browser;
            unset($session->id, $session->user_agent);

            return $session;
        });
        $activity = null;
        $activityCategories = [
            'security' => ['password_changed', 'session_revoked', 'sessions_revoked', 'admin_mfa_enabled', 'admin_mfa_codes_rotated', 'admin_recovery_used', 'admin_email_requested', 'admin_email_changed', 'admin_email_cancelled', 'admin_delivery_retry'],
            'account' => ['admin_name_updated', 'admin_phone_updated', 'admin_photo_updated', 'admin_photo_removed', 'preferences_updated', 'notification_prefs_updated'],
            'administration' => ['overview', 'member_search', 'member_list', 'member_view', 'deletion_list', 'audit_list', 'global_search'],
        ];
        if ($section === 'activity') {
            $filters = $request->validate([
                'action' => ['nullable', 'string', 'max:32', 'regex:/^[a-z_]+$/'],
                'category' => ['nullable', Rule::in(array_keys($activityCategories))],
                'q' => ['nullable', 'string', 'max:32', 'regex:/^[a-zA-Z0-9 ]+$/'],
                'from' => ['nullable', 'date_format:Y-m-d'],
                'to' => array_filter(['nullable', 'date_format:Y-m-d', $request->filled('from') ? 'after_or_equal:from' : null]),
                'sort' => ['nullable', 'in:newest,oldest'],
            ]);
            $query = DB::table('admin_access_events')->where('actor_id', $request->user()->id);
            if (! empty($filters['action'])) {
                $query->where('action', $filters['action']);
            }
            if (! empty($filters['category'])) {
                $query->whereIn('action', $activityCategories[$filters['category']]);
            }
            if (! empty($filters['q'])) {
                $term = trim($filters['q']);
                $query->where(function ($search) use ($term): void {
                    $search->where('action', 'like', '%'.str_replace(' ', '_', strtolower($term)).'%');
                    if (ctype_digit($term)) {
                        $search->orWhere('id', (int) $term);
                    }
                });
            }
            if (! empty($filters['from'])) {
                $query->where('occurred_at', '>=', CarbonImmutable::parse($filters['from'], $preferences->timezone)->startOfDay()->setTimezone(config('app.timezone')));
            }
            if (! empty($filters['to'])) {
                $query->where('occurred_at', '<', CarbonImmutable::parse($filters['to'], $preferences->timezone)->addDay()->startOfDay()->setTimezone(config('app.timezone')));
            }
            $direction = ($filters['sort'] ?? 'newest') === 'oldest' ? 'asc' : 'desc';
            $activity = $query->orderBy('occurred_at', $direction)->orderBy('id', $direction)->paginate($preferences->activity_per_page)->withQueryString();
        }

        return response()->view('identity.admin.settings', compact('sessions', 'sessionsAvailable', 'section', 'activity', 'preferences', 'activityCategories', 'adminMfa', 'mfaQr', 'pendingEmailChange', 'emailMfaEnabled'))->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function preferences(Request $request)
    {
        Gate::authorize('access-admin-workspace');
        $data = $request->validate([
            'timezone' => ['required', 'timezone'],
            'date_format' => ['required', Rule::in(['d M Y', 'Y-m-d', 'd/m/Y'])],
            'time_format' => ['required', Rule::in(['h:i A', 'H:i'])],
            'activity_per_page' => ['required', 'integer', Rule::in([10, 20, 50])],
            'sidebar_collapsed' => ['sometimes', 'boolean'],
        ]);
        DB::transaction(function () use ($request, $data): void {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            Gate::forUser($user)->authorize('access-admin-workspace');
            $preferences = DB::table('admin_display_preferences')->where('user_id', $user->id);
            if ($preferences->exists()) {
                $preferences->update($data + ['updated_at' => now()]);
            } else {
                DB::table('admin_display_preferences')->insert($data + ['user_id' => $user->id, 'updated_at' => now(), 'created_at' => now()]);
            }
            DB::table('admin_access_events')->insert(['actor_id' => $user->id, 'action' => 'preferences_updated', 'occurred_at' => now()]);
        });

        return to_route('admin.settings.preferences')->with('status', 'Display preferences saved.');
    }

    public function sidebar(Request $request)
    {
        Gate::authorize('access-admin-workspace');
        $data = $request->validate(['sidebar_collapsed' => ['required', 'boolean']]);
        DB::transaction(function () use ($request, $data): void {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            Gate::forUser($user)->authorize('access-admin-workspace');
            $query = DB::table('admin_display_preferences')->where('user_id', $user->id);
            if ($query->exists()) {
                $query->update(['sidebar_collapsed' => $data['sidebar_collapsed'], 'updated_at' => now()]);
            } else {
                DB::table('admin_display_preferences')->insert(['user_id' => $user->id, 'sidebar_collapsed' => $data['sidebar_collapsed'], 'created_at' => now(), 'updated_at' => now()]);
            }
        });

        return response()->noContent()->header('Cache-Control', 'private, no-store');
    }

    public function phone(Request $request)
    {
        Gate::authorize('access-admin-workspace');
        $data = $request->validate([
            'contact_phone' => ['nullable', 'string', 'max:40', function (string $attribute, mixed $value, \Closure $fail): void {
                if (! str_starts_with($value, '+') || ContactPhone::normalize($value) === null) {
                    $fail('Enter a valid mobile number in international format, including the country code.');
                }
            }],
            'current_password' => ['required', 'string', 'current_password', 'max:256'],
        ]);
        DB::transaction(function () use ($request, $data): void {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            Gate::forUser($user)->authorize('access-admin-workspace');
            abort_unless(Hash::check($data['current_password'], $user->password), 403);
            $phone = filled($data['contact_phone'] ?? null) ? ContactPhone::normalize($data['contact_phone']) : null;
            if ($user->contact_phone !== $phone) {
                $user->forceFill(['contact_phone' => $phone])->save();
                $audit = DB::table('admin_access_events')->insertGetId(['actor_id' => $user->id, 'action' => 'admin_phone_updated', 'occurred_at' => now()]);
                app(AdminSecurityNotifications::class)->record($user, 'phone_changed', $audit);
            }
        });

        return to_route('admin.settings')->with('status', 'Phone number updated.');
    }

    private function sessionReference(int $userId, string $sessionId): string
    {
        return hash_hmac('sha256', 'admin-session|'.$userId.'|'.$sessionId, config('app.key'));
    }

    public function personal(Request $request)
    {
        Gate::authorize('access-admin-workspace');
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'current_password' => ['required', 'string', 'current_password', 'max:256']]);
        DB::transaction(function () use ($request, $data): void {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            Gate::forUser($user)->authorize('access-admin-workspace');
            abort_unless(Hash::check($data['current_password'], $user->password), 403);
            $user->forceFill(['name' => trim($data['name'])])->save();
            DB::table('admin_access_events')->insert(['actor_id' => $user->id, 'action' => 'admin_name_updated', 'occurred_at' => now()]);
        });

        return to_route('admin.settings')->with('status', 'Account information updated.');
    }

    public function revokeSession(Request $request, string $reference)
    {
        Gate::authorize('access-admin-workspace');
        abort_unless($this->sessionsAvailable(), 404);
        $data = $request->validate(['current_password' => ['required', 'string', 'current_password', 'max:256'], 'confirm' => ['accepted']]);
        DB::transaction(function () use ($request, $reference, $data): void {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            Gate::forUser($user)->authorize('access-admin-workspace');
            abort_unless(Hash::check($data['current_password'], $user->password), 403);
            $sessions = DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->get(['id']);
            $target = $sessions->first(fn ($session) => hash_equals($this->sessionReference($user->id, $session->id), $reference));
            abort_unless($target && ! hash_equals($request->session()->getId(), $target->id), 404);
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->where('id', $target->id)->delete();
            $user->forceFill(['remember_token' => Str::random(60)])->save();
            $audit = DB::table('admin_access_events')->insertGetId(['actor_id' => $user->id, 'action' => 'session_revoked', 'occurred_at' => now()]);
            app(AdminSecurityNotifications::class)->record($user, 'session_revoked', $audit);
        });

        return to_route('admin.settings.sessions.view')->with('status', 'Session signed out.');
    }

    public function password(Request $request)
    {
        Gate::authorize('access-admin-workspace');
        $data = $request->validate(['current_password' => ['required', 'string', 'current_password', 'max:256'], 'password' => [...PasswordRules::rules(), 'different:current_password']]);
        DB::transaction(function () use ($request, $data): void {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            Gate::forUser($user)->authorize('access-admin-workspace');
            abort_unless(Hash::check($data['current_password'], $user->password), 403);
            $user->forceFill(['password' => $data['password'], 'remember_token' => Str::random(60)])->save();
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();
            if ($this->sessionsAvailable()) {
                DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->where('id', '!=', $request->session()->getId())->delete();
            }
            $audit = DB::table('admin_access_events')->insertGetId(['actor_id' => $user->id, 'action' => 'password_changed', 'occurred_at' => now()]);
            app(AdminSecurityNotifications::class)->record($user, 'password_changed', $audit);
            $request->user()->setRawAttributes($user->getAttributes(), true);
        });
        $request->session()->regenerate();

        return to_route('admin.settings')->with('status', 'Password changed.');
    }

    public function revokeOthers(Request $request)
    {
        Gate::authorize('access-admin-workspace');
        abort_unless($this->sessionsAvailable(), 404);
        $data = $request->validate(['current_password' => ['required', 'string', 'current_password', 'max:256']]);
        DB::transaction(function () use ($request, $data): void {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            Gate::forUser($user)->authorize('access-admin-workspace');
            abort_unless(Hash::check($data['current_password'], $user->password), 403);
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->where('id', '!=', $request->session()->getId())->delete();
            $user->forceFill(['remember_token' => Str::random(60)])->save();
            $audit = DB::table('admin_access_events')->insertGetId(['actor_id' => $user->id, 'action' => 'sessions_revoked', 'occurred_at' => now()]);
            app(AdminSecurityNotifications::class)->record($user, 'sessions_revoked', $audit);
        });

        return to_route('admin.settings')->with('status', 'Other sessions signed out.');
    }
}
