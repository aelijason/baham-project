<?php

namespace App\Modules\Verification\Http;

use App\Http\Controllers\Controller;
use App\Modules\Verification\Images\SyntheticReviewImages;
use App\Modules\Verification\Models\SyntheticVerification;
use App\Modules\Verification\SyntheticPreview;
use App\Modules\Verification\SyntheticVerificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class SyntheticVerificationController extends Controller
{
    private function ensurePreview(Request $request): void
    {
        abort_unless(SyntheticPreview::enabled() && $request->user() && SyntheticPreview::account($request->user()), 403);
    }

    public function member(Request $request): View
    {
        $this->ensurePreview($request);
        Gate::authorize('submit-synthetic-verification');
        $record = SyntheticVerification::query()->where('user_id', $request->user()->id)->first();

        $hasImages = $record && DB::table('synthetic_review_images')->where('verification_id', $record->id)->exists();

        return view('verification.member', ['record' => $record, 'hasImages' => $hasImages]);
    }

    public function submit(Request $request, SyntheticVerificationService $service): RedirectResponse
    {
        $this->ensurePreview($request);
        Gate::authorize('submit-synthetic-verification');
        $data = $request->validate(['method' => ['required', Rule::in(['face', 'cnic'])]]);
        $fields = $data['method'] === 'face' ? ['front', 'left', 'right'] : ['front', 'back'];
        $request->validate(array_fill_keys($fields, ['required', 'file', 'max:1']));
        foreach ($fields as $field) {
            $file = $request->file($field);
            if (! $file->isValid() || $file->getSize() !== strlen(SyntheticVerificationService::FIXTURE)
                || file_get_contents($file->getRealPath()) !== SyntheticVerificationService::FIXTURE) {
                throw ValidationException::withMessages([$field => __('synthetic.invalid_fixture')]);
            }
        }
        $service->submit($request->user(), SyntheticVerificationService::FIXTURE, $data['method']);

        return to_route('synthetic.member')->with('status', __('synthetic.submitted'));
    }

    public function fixture(Request $request): Response
    {
        $this->ensurePreview($request);
        Gate::authorize('submit-synthetic-verification');

        return response(SyntheticVerificationService::FIXTURE, 200, ['Content-Type' => 'text/plain; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="baham-synthetic-fixture.txt"', 'Cache-Control' => 'no-store']);
    }

    public function queue(Request $request): View
    {
        $this->ensurePreview($request);
        $records = SyntheticVerification::query()->where('status', 'pending')->orderBy('id')->paginate(20);
        $positions = DB::table('synthetic_review_images')->whereIn('verification_id', $records->pluck('id'))->get(['verification_id', 'position'])->groupBy('verification_id');

        return view('verification.queue', ['records' => $records, 'positions' => $positions]);
    }

    public function generateImages(Request $request, SyntheticReviewImages $images): RedirectResponse
    {
        $this->ensurePreview($request);
        Gate::authorize('submit-synthetic-verification');
        $record = SyntheticVerification::query()->where('user_id', $request->user()->id)->firstOrFail();
        $images->create($request->user(), $record, $record->method ?? '');

        return to_route('synthetic.member')->with('status', __('synthetic.images_generated'));
    }

    public function viewImage(Request $request, SyntheticVerification $record, string $position, SyntheticReviewImages $images): Response
    {
        $this->ensurePreview($request);
        $jpeg = $images->view($request->user(), $record, $position);

        return response($jpeg, 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; sandbox"]);
    }

    public function removeImages(Request $request, SyntheticReviewImages $images): RedirectResponse
    {
        $this->ensurePreview($request);
        $record = SyntheticVerification::query()->where('user_id', $request->user()->id)->firstOrFail();
        $images->removeRejected($request->user(), $record);

        return to_route('synthetic.member')->with('status', __('synthetic.removed'));
    }

    public function restart(Request $request, SyntheticVerificationService $service): RedirectResponse
    {
        $this->ensurePreview($request);
        $service->restart($request->user());

        return to_route('synthetic.member')->with('status', __('synthetic.restarted'));
    }

    public function review(Request $request, SyntheticVerification $record, SyntheticVerificationService $service): RedirectResponse
    {
        $this->ensurePreview($request);
        Gate::authorize('review-synthetic-verification', [$record]);
        $data = $request->validate(['decision' => ['required', Rule::in(['approved', 'rejected'])]]);
        $service->review($request->user(), $record, $data['decision']);

        return to_route('synthetic.queue')->with('status', __('synthetic.reviewed'));
    }
}
