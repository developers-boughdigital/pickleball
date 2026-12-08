<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\PaddleQuestion;
use App\Models\PaddleReview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * Gear > Questions and reviews: what players send from the paddle pages. Nothing shows on
 * the site until the team answers a question or approves a review.
 */
class GearInboxController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:gear.view', only: ['index']),
            new Middleware('permission:gear.publish', only: ['answer', 'review']),
            new Middleware('permission:gear.delete', only: ['destroyQuestion', 'destroyReview']),
        ];
    }

    public function index(Request $request): View
    {
        $show = $request->query('show') === 'all' ? 'all' : 'waiting';

        return view('admin.gear.inbox', [
            'show' => $show,
            'questions' => PaddleQuestion::with(['paddle.brand', 'user'])
                ->when($show === 'waiting', fn ($query) => $query->where('published', false))
                ->latest()->limit(100)->get(),
            'reviews' => PaddleReview::with(['paddle.brand', 'user'])
                ->when($show === 'waiting', fn ($query) => $query->where('published', false))
                ->latest()->limit(100)->get(),
        ]);
    }

    public function answer(Request $request, PaddleQuestion $question): RedirectResponse
    {
        $data = $request->validateWithBag("question{$question->id}", [
            'question' => ['required', 'string', 'max:500'],
            'answer' => ['nullable', 'string', 'max:3000', 'required_if:published,1'],
            'published' => ['nullable', 'boolean'],
        ], ['answer.required_if' => 'Write an answer before showing it on the site.']);

        $question->update([...$data, 'published' => (bool) ($data['published'] ?? false)]);
        ActivityLog::record('gear.question.answered', "Answered a question on {$question->paddle->fullName()}", $question->paddle, $question->paddle->fullName());

        return back()->with('status', $question->published ? 'Answer saved and shown on the paddle page.' : 'Answer saved, not shown yet.');
    }

    public function review(Request $request, PaddleReview $review): RedirectResponse
    {
        $review->update(['published' => $request->boolean('published')]);
        ActivityLog::record($review->published ? 'gear.review.approved' : 'gear.review.hidden',
            ($review->published ? 'Approved' : 'Hid').' a player review of '.$review->paddle->fullName(), $review->paddle, $review->paddle->fullName());

        return back()->with('status', $review->published ? 'Review approved. It shows on the paddle page.' : 'Review hidden.');
    }

    public function destroyQuestion(PaddleQuestion $question): RedirectResponse
    {
        $question->delete();

        return back()->with('status', 'Question deleted.');
    }

    public function destroyReview(PaddleReview $review): RedirectResponse
    {
        $review->delete();

        return back()->with('status', 'Review deleted.');
    }
}
