<?php

namespace App\Modules\Discovery;

use App\Http\Controllers\Controller;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class SyntheticMemberReportAdminController extends Controller
{
    private function authorizeAdmin(Request $request): void
    {
        Gate::authorize('access-admin-workspace');
    }

    private function reports(): Builder
    {
        return DB::table('synthetic_member_reports');
    }

    public function index(Request $request)
    {
        $this->authorizeAdmin($request);
        $data = $request->validate(['status' => ['nullable', Rule::in(['pending', 'under_review', 'resolved', 'dismissed'])], 'reference' => ['nullable', 'integer', 'min:1']]);
        $query = $this->reports()->orderByDesc('id');
        if (filled($data['status'] ?? null)) {
            $query->where('status', $data['status']);
        }
        if (filled($data['reference'] ?? null)) {
            $query->where('id', $data['reference']);
        }

        $perPage = DB::table('admin_display_preferences')->where('user_id', $request->user()->id)->value('activity_per_page') ?? 20;

        return response()->view('discovery.admin-reports', ['reports' => $query->paginate($perPage)->withQueryString()])->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, int $id)
    {
        $this->authorizeAdmin($request);
        $report = $this->reports()->where('id', $id)->first();
        abort_unless($report, 404);
        DB::table('synthetic_member_report_events')->insert(['report_id' => $id, 'actor_id' => $request->user()->id, 'action' => 'viewed', 'created_at' => now()]);
        $events = DB::table('synthetic_member_report_events')->where('report_id', $id)->orderBy('id')->get();
        $report->description = $report->description ? Crypt::decryptString($report->description) : null;
        foreach ($events as $event) {
            $event->note = $event->note ? Crypt::decryptString($event->note) : null;
        }

        return response()->view('discovery.admin-report-detail', compact('report', 'events'))->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, int $id)
    {
        $this->authorizeAdmin($request);
        $input = $request->validate(['action' => ['required', Rule::in(['under_review', 'resolved', 'dismissed', 'note'])], 'note' => ['nullable', 'string', 'max:1000', Rule::requiredIf(in_array($request->input('action'), ['resolved', 'dismissed', 'note'], true))]]);
        DB::transaction(function () use ($request, $id, $input): void {
            $report = $this->reports()->where('id', $id)->lockForUpdate()->first();
            abort_unless($report, 404);
            $action = $input['action'];
            if (in_array($report->status, ['resolved', 'dismissed'], true) || ($action === 'under_review' && $report->status !== 'pending') || (in_array($action, ['resolved', 'dismissed'], true) && $report->status !== 'under_review')) {
                throw ValidationException::withMessages(['action' => __('search_profiles.report_invalid_transition')]);
            }
            if ($action !== 'note') {
                DB::table('synthetic_member_reports')->where('id', $id)->update(['status' => $action, 'updated_at' => now()]);
            }
            DB::table('synthetic_member_report_events')->insert(['report_id' => $id, 'actor_id' => $request->user()->id, 'action' => $action, 'note' => filled($input['note'] ?? null) ? Crypt::encryptString(trim($input['note'])) : null, 'created_at' => now()]);
        });

        return to_route('discovery.admin-reports.show', $id)->with('toast', __('search_profiles.report_updated'));
    }
}
