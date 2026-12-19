<?php

namespace App\Services;

use App\Http\Controllers\Customer\ProjectController as CustomerProjectController;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\ServiceRequest;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Customer ratings and reviews of completed projects.
 *
 *   - The customer rates a completed project once (1 to 5 stars), with an optional
 *     written review of up to 500 characters. A review is final once sent.
 *   - The Project Manager features reviews on the website; only reviews with text can be
 *     featured.
 *   - The website shows the featured reviews with the customer's first name, the initial
 *     of the last name and the event type. They are cached, and the cache is cleared
 *     whenever a review is featured or unfeatured.
 *
 * The review lives on the project row (projects.customer_rating, customer_review_text,
 * customer_reviewed_at, featured_on_website).
 */
class ProjectReviews
{
    public const MAX_RATING = 5;

    public const TEXT_MAX = 500;

    public const PAGE_SIZE = 10;

    /** Featured reviews shown on the website, newest first. */
    public const WEBSITE_LIMIT = 8;

    public const WEBSITE_CACHE_KEY = 'website.testimonials';

    public const RATING_WORDS = [1 => 'Poor', 2 => 'Fair', 3 => 'Good', 4 => 'Very good', 5 => 'Excellent'];

    /** Event types shown with a different name ("Corporate" reads "Corporate Event Client"). */
    private const EVENT_NAMES = ['Corporate' => 'Corporate Event'];

    /* ---------------- Customer ---------------- */

    /**
     * What the Completed step shows: the review, or whether one can be sent. Uses the
     * project row and its status only.
     *
     * @return array{canReview: bool, rating: int|null, text: string|null, reviewedAt: string|null, maxLength: int}|null
     */
    public function forCustomer(Project $project): ?array
    {
        $project->loadMissing('status:status_id,status_name');

        if ($project->status?->status_name !== ProjectStatus::COMPLETED) {
            return null;
        }

        return [
            'canReview' => $project->customer_reviewed_at === null,
            'rating' => $project->customer_rating,
            'text' => $project->customer_review_text,
            'reviewedAt' => $project->customer_reviewed_at?->toDateString(),
            'maxLength' => self::TEXT_MAX,
        ];
    }

    /** Why this project can't be reviewed now, or null when it can. */
    public function blockedReason(Project $project): ?string
    {
        $project->loadMissing('status:status_id,status_name');

        return match (true) {
            $project->status?->status_name !== ProjectStatus::COMPLETED => 'You can rate your project once it is completed.',
            $project->customer_reviewed_at !== null => 'You have already sent a review for this project.',
            default => null,
        };
    }

    /**
     * Saves the review. The update only applies while no review exists yet, so a second
     * submission (e.g. a double click) can't overwrite the first.
     *
     * @return bool false when a review was already saved
     */
    public function submit(Project $project, int $rating, ?string $text): bool
    {
        $text = $text !== null ? trim($text) : null;

        $saved = Project::query()
            ->whereKey($project->project_id)
            ->whereNull('customer_reviewed_at')
            ->update([
                'customer_rating' => $rating,
                'customer_review_text' => $text === '' ? null : $text,
                'customer_reviewed_at' => Carbon::now(AppointmentScheduler::TIMEZONE),
                'featured_on_website' => false,
            ]);

        return $saved === 1;
    }

    /**
     * The customer's completed projects still waiting for a rating, for the sidebar count.
     */
    public function waitingCount(int $userId): int
    {
        return Project::query()
            ->where('current_status_id', ProjectStatus::idFor(ProjectStatus::COMPLETED))
            ->whereNull('customer_reviewed_at')
            ->whereHas('serviceRequest.customer', fn ($q) => $q->where('user_id', $userId))
            ->count();
    }

    /**
     * The customer's Ratings & Reviews page: completed projects waiting for a rating, and
     * one page of the reviews already sent (newest first).
     *
     * @return array{waiting: list<array<string, mixed>>, reviewed: array{rows: list<array<string, mixed>>, page: int, pageSize: int, total: int}}
     */
    public function forCustomerPage(int $userId, int $page): array
    {
        $mine = fn ($q) => $q->whereHas('serviceRequest.customer', fn ($c) => $c->where('user_id', $userId));
        $columns = ['project_id', 'project_code', 'service_request_id', 'customer_rating', 'customer_review_text', 'customer_reviewed_at'];
        $relations = [
            'serviceRequest:service_request_id,customer_id,event_type_id,request_type,project_title,start_date,end_date',
            'serviceRequest.customer:customer_id,first_name,last_name',
            'serviceRequest.eventType:event_type_id,event_type_name',
        ];

        $row = fn (Project $p) => [
            'projectId' => $p->project_id,
            'code' => (string) $p->project_code,
            'title' => CustomerProjectController::titleOf($p->serviceRequest),
            'startDate' => $p->serviceRequest?->start_date?->toDateString(),
            'endDate' => $p->serviceRequest?->end_date?->toDateString(),
            'rating' => $p->customer_rating,
            'text' => $p->customer_review_text,
            'reviewedAt' => $p->customer_reviewed_at?->toDateString(),
        ];

        $waiting = Project::query()
            ->select($columns)
            ->tap($mine)
            ->where('current_status_id', ProjectStatus::idFor(ProjectStatus::COMPLETED))
            ->whereNull('customer_reviewed_at')
            ->with($relations)
            ->orderByDesc('project_id')
            ->get()
            ->map($row)
            ->values()
            ->all();

        $reviewed = Project::query()
            ->select($columns)
            ->tap($mine)
            ->whereNotNull('customer_reviewed_at')
            ->with($relations)
            ->orderByDesc('customer_reviewed_at')
            ->orderByDesc('project_id')
            ->paginate(self::PAGE_SIZE, page: $page);

        return [
            'waiting' => $waiting,
            'reviewed' => [
                'rows' => collect($reviewed->items())->map($row)->values()->all(),
                'page' => $reviewed->currentPage(),
                'pageSize' => $reviewed->perPage(),
                'total' => $reviewed->total(),
            ],
        ];
    }

    /* ---------------- Project Manager ---------------- */

    /**
     * One page of reviews, newest first. Filter: all | featured | not_featured.
     */
    public function page(string $filter, int $page): LengthAwarePaginator
    {
        return Project::query()
            ->select(['project_id', 'project_code', 'service_request_id', 'customer_rating', 'customer_review_text', 'customer_reviewed_at', 'featured_on_website'])
            ->whereNotNull('customer_reviewed_at')
            ->when($filter === 'featured', fn ($q) => $q->where('featured_on_website', true))
            ->when($filter === 'not_featured', fn ($q) => $q->where('featured_on_website', false))
            ->with([
                'serviceRequest:service_request_id,customer_id,event_type_id,request_type,project_title',
                'serviceRequest.customer:customer_id,first_name,last_name',
                'serviceRequest.eventType:event_type_id,event_type_name',
            ])
            ->orderByDesc('customer_reviewed_at')
            ->orderByDesc('project_id')
            ->paginate(self::PAGE_SIZE, page: $page)
            ->through(fn (Project $p) => [
                'projectId' => $p->project_id,
                'code' => (string) $p->project_code,
                'title' => CustomerProjectController::titleOf($p->serviceRequest),
                'customer' => trim($p->serviceRequest?->customer?->first_name.' '.$p->serviceRequest?->customer?->last_name),
                'rating' => (int) $p->customer_rating,
                'text' => $p->customer_review_text,
                'reviewedAt' => $p->customer_reviewed_at?->toDateString(),
                'featured' => (bool) $p->featured_on_website,
            ]);
    }

    /**
     * Average and count of all reviews, for the Reviews page header.
     *
     * @return array{count: int, average: float|null}
     */
    public function totals(): array
    {
        $row = Project::query()->whereNotNull('customer_reviewed_at')
            ->selectRaw('count(*) as total, avg(customer_rating) as average')
            ->first();

        $count = (int) ($row->total ?? 0);

        return ['count' => $count, 'average' => $count > 0 ? round((float) $row->average, 1) : null];
    }

    /** Why this review can't be featured, or null when it can. */
    public function featureBlockedReason(Project $project, bool $featured): ?string
    {
        return match (true) {
            $project->customer_reviewed_at === null => 'This project has no review yet.',
            $featured && blank($project->customer_review_text) => 'Only reviews with written text can be featured.',
            default => null,
        };
    }

    public function setFeatured(Project $project, bool $featured): void
    {
        $project->update(['featured_on_website' => $featured]);
        Cache::forget(self::WEBSITE_CACHE_KEY);
    }

    /* ---------------- Owner ---------------- */

    /**
     * The Owner dashboard's feedback panel: average, the 1–5 breakdown and the two
     * latest reviews.
     *
     * @return array{count: int, average: float|null, breakdown: list<array{stars: int, count: int}>, latest: list<array<string, mixed>>}
     */
    public function summary(): array
    {
        $counts = Project::query()
            ->whereNotNull('customer_reviewed_at')
            ->select('customer_rating', DB::raw('count(*) as total'))
            ->groupBy('customer_rating')
            ->pluck('total', 'customer_rating');

        $count = (int) $counts->sum();
        $sum = $counts->reduce(fn ($carry, $total, $stars) => $carry + (int) $stars * (int) $total, 0);

        $latest = Project::query()
            ->select(['project_id', 'project_code', 'service_request_id', 'customer_rating', 'customer_review_text', 'customer_reviewed_at'])
            ->whereNotNull('customer_reviewed_at')
            ->with([
                'serviceRequest:service_request_id,customer_id,event_type_id,request_type,project_title',
                'serviceRequest.customer:customer_id,first_name,last_name',
                'serviceRequest.eventType:event_type_id,event_type_name',
            ])
            ->orderByDesc('customer_reviewed_at')
            ->orderByDesc('project_id')
            ->limit(2)
            ->get()
            ->map(fn (Project $p) => [
                'projectId' => $p->project_id,
                'title' => CustomerProjectController::titleOf($p->serviceRequest),
                'rating' => (int) $p->customer_rating,
                'text' => $p->customer_review_text,
                'reviewedAt' => $p->customer_reviewed_at?->toDateString(),
            ])
            ->all();

        return [
            'count' => $count,
            'average' => $count > 0 ? round($sum / $count, 1) : null,
            'breakdown' => array_map(fn (int $stars) => ['stars' => $stars, 'count' => (int) ($counts[$stars] ?? 0)], range(self::MAX_RATING, 1)),
            'latest' => $latest,
        ];
    }

    /* ---------------- Website ---------------- */

    /**
     * The featured reviews for the landing page, cached until a review is featured or
     * unfeatured. An empty list means the page keeps its default testimonials.
     *
     * @return list<array{name: string, role: string, quote: string, rating: int}>
     */
    public function forWebsite(): array
    {
        return Cache::rememberForever(self::WEBSITE_CACHE_KEY, fn () => Project::query()
            ->select(['project_id', 'service_request_id', 'customer_rating', 'customer_review_text', 'customer_reviewed_at'])
            ->where('featured_on_website', true)
            ->whereNotNull('customer_reviewed_at')
            ->whereNotNull('customer_review_text')
            ->with([
                'serviceRequest:service_request_id,customer_id,event_type_id,request_type',
                'serviceRequest.customer:customer_id,first_name,last_name',
                'serviceRequest.eventType:event_type_id,event_type_name',
            ])
            ->orderByDesc('customer_reviewed_at')
            ->limit(self::WEBSITE_LIMIT)
            ->get()
            ->map(fn (Project $p) => [
                'name' => $this->publicName($p->serviceRequest?->customer?->first_name, $p->serviceRequest?->customer?->last_name),
                'role' => $this->publicRole($p->serviceRequest),
                'quote' => (string) $p->customer_review_text,
                'rating' => (int) $p->customer_rating,
            ])
            ->values()
            ->all());
    }

    /** "Andrea S." */
    public function publicName(?string $first, ?string $last): string
    {
        $first = trim((string) $first);
        $initial = mb_strtoupper(mb_substr(trim((string) $last), 0, 1));

        return $initial === '' ? $first : "{$first} {$initial}.";
    }

    /** "Wedding Client", "Corporate Event Client", "Custom Project Client". */
    private function publicRole(?ServiceRequest $request): string
    {
        if ($request === null || $request->isCustom()) {
            return 'Custom Project Client';
        }

        $type = (string) ($request->eventType?->event_type_name ?? 'Event');

        return (self::EVENT_NAMES[$type] ?? $type).' Client';
    }
}
