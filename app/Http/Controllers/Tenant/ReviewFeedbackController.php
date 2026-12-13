<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\PerformanceReview;
use App\Models\ReviewFeedback;
use App\Services\Performance\FeedbackService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** 360° feedback: request (reviewer/HR), give or decline (the asked colleague). */
class ReviewFeedbackController extends Controller
{
    public function __construct(private readonly FeedbackService $feedback) {}

    public function request(Request $request, int $id): RedirectResponse
    {
        $review = PerformanceReview::query()->with('cycle', 'employee')->findOrFail($id);
        $v = $request->validate([
            'employee_ids' => ['required', 'array', 'min:1', 'max:20'], 'employee_ids.*' => ['integer'],
            'relationship' => ['required', Rule::in(ReviewFeedback::RELATIONSHIPS)],
        ]);
        $n = $this->feedback->request($review, array_map('intval', $v['employee_ids']), $v['relationship'], $request->user());

        return back()->with('status', __('performance.feedback.requested', ['count' => $n]));
    }

    public function show(Request $request, int $id): View
    {
        $fb = ReviewFeedback::query()->with('review.cycle', 'review.employee.designation', 'reviewer')->findOrFail($id);
        abort_unless($this->feedback->isReviewer($fb, $request->user()), 404);

        return view('tenant.performance.feedback', ['fb' => $fb, 'scale' => $fb->review->cycle->scale()]);
    }

    public function submit(Request $request, int $id): RedirectResponse
    {
        $fb = ReviewFeedback::query()->with('review.cycle', 'reviewer')->findOrFail($id);
        abort_unless($this->feedback->isReviewer($fb, $request->user()), 404);
        if ($request->input('action') === 'decline') {
            $this->feedback->decline($fb, $request->user());

            return redirect()->route('tenant.performance.index')->with('status', __('performance.feedback.declined'));
        }
        $v = $request->validate([
            'rating' => ['required', 'integer', 'between:1,'.count($fb->review->cycle->scale())],
            'strengths' => ['required', 'string', 'max:5000'], 'improvements' => ['nullable', 'string', 'max:5000'],
        ]);
        $this->feedback->submit($fb, $request->user(), $v);

        return redirect()->route('tenant.performance.index')->with('status', __('performance.feedback.submitted'));
    }
}
