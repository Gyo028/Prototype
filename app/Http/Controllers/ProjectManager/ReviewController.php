<?php

namespace App\Http\Controllers\ProjectManager;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Services\ProjectReviews;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Project Manager > Reviews: every customer review, newest first, 10 per page, with a
 * switch to feature a review on the website.
 */
class ReviewController extends Controller
{
    public const FILTERS = ['all', 'featured', 'not_featured'];

    public function __construct(private readonly ProjectReviews $reviews) {}

    public function index(Request $request): Response
    {
        $filter = in_array($request->query('filter'), self::FILTERS, true) ? $request->query('filter') : 'all';
        $page = max(1, (int) $request->query('page', 1));
        $reviews = $this->reviews->page($filter, $page);

        return Inertia::render('project-manager/reviews', [
            'filter' => $filter,
            'reviews' => [
                'rows' => $reviews->items(),
                'page' => $reviews->currentPage(),
                'pageSize' => $reviews->perPage(),
                'total' => $reviews->total(),
            ],
            'totals' => fn () => $this->reviews->totals(),
        ]);
    }

    public function feature(Request $request, Project $project): RedirectResponse
    {
        $featured = $request->boolean('featured');

        if ($reason = $this->reviews->featureBlockedReason($project, $featured)) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $reason]);

            return back();
        }

        $this->reviews->setFeatured($project, $featured);
        Inertia::flash('toast', ['type' => 'success', 'message' => $featured ? 'The review is now featured on the website.' : 'The review is no longer featured.']);

        return back();
    }
}
