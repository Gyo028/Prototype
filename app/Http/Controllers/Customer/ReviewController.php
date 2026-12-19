<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Services\InAppNotifications;
use App\Services\ProjectReviews;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The customer's ratings and reviews: the Ratings & Reviews page (completed projects
 * waiting for a rating, and the reviews sent), and sending a review from a completed
 * project's Completed step. A review is 1 to 5 stars with optional text, final once sent.
 */
class ReviewController extends Controller
{
    public function __construct(private readonly ProjectReviews $reviews) {}

    public function index(Request $request): Response
    {
        $page = max(1, (int) $request->query('page', 1));

        return Inertia::render('customer/reviews', $this->reviews->forCustomerPage((int) $request->user()->id, $page));
    }

    public function store(Request $request, Project $project): RedirectResponse
    {
        ProjectController::ensureOwned($request, $project);

        $data = $request->validate([
            'rating' => ['required', 'integer', 'min:1', 'max:'.ProjectReviews::MAX_RATING],
            'text' => ['nullable', 'string', 'max:'.ProjectReviews::TEXT_MAX],
        ], [
            'rating.required' => 'Choose a rating from 1 to 5 stars.',
            'rating.min' => 'Choose a rating from 1 to 5 stars.',
            'rating.max' => 'Choose a rating from 1 to 5 stars.',
            'text.max' => 'Keep your review to '.ProjectReviews::TEXT_MAX.' characters or fewer.',
        ]);

        if ($reason = $this->reviews->blockedReason($project)) {
            return back()->withErrors(['rating' => $reason]);
        }

        if (! $this->reviews->submit($project, (int) $data['rating'], $data['text'] ?? null)) {
            return back()->withErrors(['rating' => 'You have already sent a review for this project.']);
        }

        $text = trim((string) ($data['text'] ?? ''));
        app(InAppNotifications::class)->reviewSubmitted($project, (int) $data['rating'], $text !== '');

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Thank you! Your review has been sent.']);

        return back();
    }
}
