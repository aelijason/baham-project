<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Http\Requests\AdminMemberSearchRequest;
use App\Modules\Profiles\Models\Preference;
use App\Modules\Profiles\Models\Profile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class AdminWorkspaceController extends Controller
{
    private function audit(Request $request, string $action, ?int $memberId = null): void
    {
        DB::table('admin_access_events')->insert(['actor_id' => $request->user()->id, 'member_id' => $memberId, 'action' => $action, 'occurred_at' => now()]);
    }

    private function membersQuery()
    {
        return DB::table('users')->where('users.role', Role::Member->value)
            ->leftJoin('profiles', 'profiles.user_id', '=', 'users.id');
    }

    public function index(Request $request)
    {
        if (! (config('identity.accounts_enabled') && config('mail.default') === 'smtp')) {
            return response()->view('identity.workspace', ['role' => Role::Admin, 'stats' => null])->header('Cache-Control', 'private, no-store');
        }
        Gate::authorize('access-admin-workspace');
        $this->audit($request, 'overview');
        $base = $this->membersQuery();
        $stats = [
            'members' => (clone $base)->count('users.id'),
            'verified' => (clone $base)->whereNotNull('users.email_verified_at')->count('users.id'),
            'pending' => (clone $base)->whereNull('users.email_verified_at')->count('users.id'),
            'complete' => (clone $base)->whereNotNull('profiles.completed_at')->count('users.id'),
            'deletions' => DB::table('deletion_requests')->join('users', 'users.id', '=', 'deletion_requests.user_id')->where('users.role', Role::Member->value)->count(),
        ];
        $recent = $base->orderByDesc('users.id')->limit(5)->get(['users.id', 'users.email', 'users.email_verified_at', 'users.created_at', 'profiles.display_name', 'profiles.completed_at']);

        return response()->view('identity.admin.dashboard', compact('stats', 'recent'))->header('Cache-Control', 'private, no-store');
    }

    public function members(AdminMemberSearchRequest $request)
    {
        $filters = $request->validated();
        $query = $this->membersQuery();
        if (filled($filters['q'] ?? null)) {
            $search = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($filters['q'])).'%';
            $query->where(function ($query) use ($search): void {
                $query->whereRaw("users.email LIKE ? ESCAPE '!'", [$search])->orWhereRaw("profiles.display_name LIKE ? ESCAPE '!'", [$search]);
            });
        }
        if (filled($filters['email_status'] ?? null)) {
            $filters['email_status'] === 'verified' ? $query->whereNotNull('users.email_verified_at') : $query->whereNull('users.email_verified_at');
        }
        if (filled($filters['profile_status'] ?? null)) {
            $filters['profile_status'] === 'complete' ? $query->whereNotNull('profiles.completed_at') : $query->whereNull('profiles.completed_at');
        }
        $members = $query->orderByDesc('users.id')->paginate(20, ['users.id', 'users.email', 'users.email_verified_at', 'users.created_at', 'profiles.display_name', 'profiles.completed_at'])->withQueryString();
        $this->audit($request, 'member_list');

        return response()->view('identity.admin.members', compact('members', 'filters'))->header('Cache-Control', 'private, no-store');
    }

    public function member(Request $request, int $member)
    {
        Gate::authorize('access-admin-workspace');
        $account = User::query()->select(['id', 'email', 'role', 'email_verified_at', 'created_at'])->where('role', Role::Member)->findOrFail($member);
        Gate::authorize('view-admin-member', $account);
        $profile = Profile::query()->where('user_id', $account->id)->first();
        $preference = Preference::query()->where('user_id', $account->id)->first();
        $deletion = DB::table('deletion_requests')->where('user_id', $account->id)->first(['requested_at']);
        $this->audit($request, 'member_view', $account->id);

        return response()->view('identity.admin.member', compact('account', 'profile', 'preference', 'deletion'))->header('Cache-Control', 'private, no-store');
    }

    public function deletions(Request $request)
    {
        Gate::authorize('access-admin-workspace');
        $request->validate(['page' => ['nullable', 'integer', 'min:1', 'max:100000']]);
        $requests = DB::table('deletion_requests')->join('users', 'users.id', '=', 'deletion_requests.user_id')
            ->where('users.role', Role::Member->value)->orderByDesc('deletion_requests.requested_at')
            ->paginate(20, ['users.id', 'users.email', 'deletion_requests.requested_at']);
        $this->audit($request, 'deletion_list');

        return response()->view('identity.admin.deletions', compact('requests'))->header('Cache-Control', 'private, no-store');
    }

    public function auditTrail(Request $request)
    {
        Gate::authorize('access-admin-workspace');
        $request->validate(['page' => ['nullable', 'integer', 'min:1', 'max:100000']]);
        $this->audit($request, 'audit_list');
        $events = DB::table('admin_access_events')->orderByDesc('id')->paginate(30);

        return response()->view('identity.admin.audit', compact('events'))->header('Cache-Control', 'private, no-store');
    }
}
