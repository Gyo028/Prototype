<?php

use App\Enums\Role;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\EmployeePosition;
use App\Models\EventType;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\OwnerDashboard;
use App\Services\ProjectReviews;
use Database\Seeders\ServiceAssetSeeder;
use Database\Seeders\WebsiteContentSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Customer ratings and reviews: the customer rates a completed project once (1 to 5
 * stars, optional text up to 500 characters); the Project Manager features reviews with
 * text on the website; the Owner dashboard summarizes them.
 */

beforeEach(function () {
    $this->withoutVite();
    $this->seed(ServiceAssetSeeder::class);
    Carbon::setTestNow(Carbon::parse('2026-12-19 10:00', 'Asia/Manila'));

    $this->pm = User::factory()->create(['role' => Role::ProjectManager]);
    [$this->customer, $this->project] = rvProject('Andrea', 'Santos', 'Wedding', ProjectStatus::COMPLETED);
});

afterEach(fn () => Carbon::setTestNow());

/** @return array{0: User, 1: Project} */
function rvProject(string $first, string $last, string $event, string $status): array
{
    $user = User::factory()->create(['role' => Role::Customer]);
    $customer = Customer::create([
        'user_id' => $user->id,
        'first_name' => $first,
        'last_name' => $last,
        'contact_number' => uniqueMobile(),
    ]);

    $request = ServiceRequest::create([
        'customer_id' => $customer->customer_id,
        'request_type' => ServiceRequest::TYPE_STANDARD,
        'event_type_id' => EventType::where('event_type_name', $event)->value('event_type_id'),
        'request_date' => '2026-09-01',
        'start_date' => '2026-12-12',
        'end_date' => '2026-12-12',
        'event_start_time' => '14:00',
        'event_end_time' => '22:00',
        'venue' => 'Garden Pavilion, Tagaytay',
        'guest_count' => 150,
        'budget_min' => 100000,
        'budget_max' => 250000,
        'request_status' => ServiceRequest::STATUS_APPROVED,
    ]);

    $manager = Employee::query()->first() ?? Employee::create([
        'position_id' => EmployeePosition::where('position_name', 'Project Manager')->value('position_id'),
        'first_name' => 'Paolo',
        'last_name' => 'Reyes',
        'contact_number' => '09181112222',
        'email' => 'pm@example.com',
    ]);

    $project = Project::create([
        'service_request_id' => $request->service_request_id,
        'project_manager_id' => $manager->employee_id,
        'current_status_id' => ProjectStatus::idFor($status),
    ])->fresh();

    return [$user, $project];
}

function rvReview(Project $project, int $rating, ?string $text, string $on, bool $featured = false): void
{
    $project->update([
        'customer_rating' => $rating,
        'customer_review_text' => $text,
        'customer_reviewed_at' => $on,
        'featured_on_website' => $featured,
    ]);
}

function rvUrl(Project $project): string
{
    return route('customer.projects.review.store', $project);
}

/* ---------------- Customer ---------------- */

test('the customer rates a completed project once, with an optional review', function () {
    $this->actingAs($this->customer)->from('/customer/projects/'.$this->project->project_id)
        ->post(rvUrl($this->project), ['rating' => 4, 'text' => '  Beautiful setup and the team was on time.  '])
        ->assertRedirect('/customer/projects/'.$this->project->project_id)
        ->assertSessionHasNoErrors();

    $p = $this->project->fresh();
    expect($p->customer_rating)->toBe(4)
        ->and($p->customer_review_text)->toBe('Beautiful setup and the team was on time.')
        ->and($p->customer_reviewed_at)->not->toBeNull()
        ->and($p->featured_on_website)->toBeFalse();
});

test('the written review is optional', function () {
    $this->actingAs($this->customer)->post(rvUrl($this->project), ['rating' => 5, 'text' => '   '])->assertSessionHasNoErrors();

    expect($this->project->fresh())
        ->customer_rating->toBe(5)
        ->customer_review_text->toBeNull();
});

test('the rating must be 1 to 5 stars and the review at most 500 characters', function () {
    $this->actingAs($this->customer);

    $this->post(rvUrl($this->project), [])->assertSessionHasErrors('rating');
    $this->post(rvUrl($this->project), ['rating' => 0])->assertSessionHasErrors('rating');
    $this->post(rvUrl($this->project), ['rating' => 6])->assertSessionHasErrors('rating');
    $this->post(rvUrl($this->project), ['rating' => 5, 'text' => str_repeat('a', 501)])->assertSessionHasErrors('text');

    expect($this->project->fresh()->customer_reviewed_at)->toBeNull();

    $this->post(rvUrl($this->project), ['rating' => 5, 'text' => str_repeat('a', 500)])->assertSessionHasNoErrors();
    expect(strlen($this->project->fresh()->customer_review_text))->toBe(500);
});

test('a project that is not completed cannot be rated', function () {
    $this->project->update(['current_status_id' => ProjectStatus::idFor(ProjectStatus::INSTALLING)]);

    $this->actingAs($this->customer)->post(rvUrl($this->project), ['rating' => 5])
        ->assertSessionHasErrors(['rating' => 'You can rate your project once it is completed.']);

    expect($this->project->fresh()->customer_reviewed_at)->toBeNull();
});

test('a review is final: a second one is refused and the first is kept', function () {
    $this->actingAs($this->customer);
    $this->post(rvUrl($this->project), ['rating' => 5, 'text' => 'First'])->assertSessionHasNoErrors();
    $this->post(rvUrl($this->project), ['rating' => 1, 'text' => 'Second'])->assertSessionHasErrors('rating');

    expect($this->project->fresh())
        ->customer_rating->toBe(5)
        ->customer_review_text->toBe('First');
});

test('another customer cannot rate the project', function () {
    [$other] = rvProject('Miguel', 'Cruz', 'Birthday', ProjectStatus::COMPLETED);

    $this->actingAs($other)->post(rvUrl($this->project), ['rating' => 5])->assertNotFound();
});

test('the Completed step gets the review form, then the sent review', function () {
    $reviews = app(ProjectReviews::class);

    expect($reviews->forCustomer($this->project))->toMatchArray(['canReview' => true, 'rating' => null, 'maxLength' => 500]);

    rvReview($this->project, 4, 'Lovely', '2026-12-18 09:00');
    expect($reviews->forCustomer($this->project->fresh()))->toMatchArray(['canReview' => false, 'rating' => 4, 'text' => 'Lovely', 'reviewedAt' => '2026-12-18']);

    [, $ongoing] = rvProject('Miguel', 'Cruz', 'Birthday', ProjectStatus::INSTALLING);
    expect($reviews->forCustomer($ongoing))->toBeNull();
});

/* ---------------- Project Manager ---------------- */

test('the Reviews page lists reviews newest first, with filters and totals', function () {
    [, $second] = rvProject('Miguel', 'Cruz', 'Birthday', ProjectStatus::COMPLETED);
    rvReview($this->project, 5, 'Beautiful setup', '2026-12-15 09:00', featured: true);
    rvReview($second, 4, null, '2026-12-17 09:00');

    $this->actingAs($this->pm)->get(route('project-manager.reviews'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('project-manager/reviews')
            ->where('filter', 'all')
            ->where('reviews.total', 2)
            ->where('reviews.pageSize', 10)
            ->where('reviews.rows.0.title', "Miguel's Birthday")
            ->where('reviews.rows.0.text', null)
            ->where('reviews.rows.1.customer', 'Andrea Santos')
            ->where('reviews.rows.1.featured', true)
            ->where('totals', ['count' => 2, 'average' => 4.5]));

    $this->actingAs($this->pm)->get(route('project-manager.reviews', ['filter' => 'featured']))
        ->assertInertia(fn (Assert $page) => $page->where('reviews.total', 1)->where('reviews.rows.0.rating', 5));
});

test('only the Project Manager can open the Reviews page', function () {
    $this->actingAs(User::factory()->create(['role' => Role::Owner]))->get(route('project-manager.reviews'))->assertForbidden();
    $this->actingAs($this->customer)->get(route('project-manager.reviews'))->assertForbidden();
});

test('a review with text can be featured and unfeatured; one without text cannot', function () {
    rvReview($this->project, 5, 'Beautiful setup', '2026-12-15 09:00');
    [, $noText] = rvProject('Miguel', 'Cruz', 'Birthday', ProjectStatus::COMPLETED);
    rvReview($noText, 4, null, '2026-12-16 09:00');

    $this->actingAs($this->pm)->patch(route('project-manager.reviews.feature', $this->project), ['featured' => true]);
    expect($this->project->fresh()->featured_on_website)->toBeTrue();

    $this->actingAs($this->pm)->patch(route('project-manager.reviews.feature', $noText), ['featured' => true]);
    expect($noText->fresh()->featured_on_website)->toBeFalse();

    $this->actingAs($this->pm)->patch(route('project-manager.reviews.feature', $this->project), ['featured' => false]);
    expect($this->project->fresh()->featured_on_website)->toBeFalse();
});

/* ---------------- Website ---------------- */

test('featured reviews show on the landing page with the first name and last initial', function () {
    $this->seed(WebsiteContentSeeder::class);
    rvReview($this->project, 5, 'Beautiful setup', '2026-12-15 09:00');

    // Nothing featured yet: the page keeps its default testimonials.
    $this->get(route('home'))->assertInertia(fn (Assert $page) => $page->where('testimonials', []));

    $this->actingAs($this->pm)->patch(route('project-manager.reviews.feature', $this->project), ['featured' => true]);
    auth()->logout();

    $this->get(route('home'))->assertInertia(fn (Assert $page) => $page->where('testimonials', [
        ['name' => 'Andrea S.', 'role' => 'Wedding Client', 'quote' => 'Beautiful setup', 'rating' => 5],
    ]));
});

test('the website list is cached and cleared when a review is featured or unfeatured', function () {
    rvReview($this->project, 5, 'Beautiful setup', '2026-12-15 09:00', featured: true);
    $reviews = app(ProjectReviews::class);

    expect($reviews->forWebsite())->toHaveCount(1)
        ->and(Cache::has(ProjectReviews::WEBSITE_CACHE_KEY))->toBeTrue();

    $reviews->setFeatured($this->project, false);

    expect(Cache::has(ProjectReviews::WEBSITE_CACHE_KEY))->toBeFalse()
        ->and($reviews->forWebsite())->toBe([]);
});

/* ---------------- Owner ---------------- */

test('the Owner dashboard summarizes all reviews', function () {
    [, $b] = rvProject('Miguel', 'Cruz', 'Birthday', ProjectStatus::COMPLETED);
    [, $c] = rvProject('Bea', 'Reyes', 'Corporate', ProjectStatus::COMPLETED);
    rvReview($this->project, 5, 'Beautiful setup', '2026-12-15 09:00');
    rvReview($b, 4, null, '2026-12-16 09:00');
    rvReview($c, 5, 'Smooth coordination', '2026-12-17 09:00');

    $f = app(OwnerDashboard::class)->feedback();

    expect($f['count'])->toBe(3)
        ->and($f['average'])->toBe(4.7)
        ->and(collect($f['breakdown'])->pluck('count', 'stars')->all())->toBe([5 => 2, 4 => 1, 3 => 0, 2 => 0, 1 => 0])
        ->and(array_column($f['latest'], 'title'))->toBe(["Bea's Corporate Event", "Miguel's Birthday"])
        ->and($f['statement'])->toBe('3 customers have left a review, with an average rating of 4.7 out of 5. 2 of them gave 5 stars.');
});

test('with no reviews the Owner panel says so', function () {
    expect(app(OwnerDashboard::class)->feedback()['statement'])->toBe('No customer reviews yet.');
});

/* ---------------- Customer > Ratings & Reviews ---------------- */

test('the Ratings & Reviews page lists completed projects to rate and the reviews sent', function () {
    // A second completed project of the same customer, already reviewed.
    $customer = Customer::where('user_id', $this->customer->id)->first();
    $reviewed = Project::create([
        'service_request_id' => ServiceRequest::create([
            'customer_id' => $customer->customer_id,
            'request_type' => ServiceRequest::TYPE_STANDARD,
            'event_type_id' => EventType::where('event_type_name', 'Birthday')->value('event_type_id'),
            'request_date' => '2026-05-01',
            'start_date' => '2026-08-15',
            'end_date' => '2026-08-15',
            'event_start_time' => '14:00',
            'event_end_time' => '22:00',
            'venue' => 'Function Room, Quezon City',
            'guest_count' => 80,
            'budget_min' => 50000,
            'budget_max' => 100000,
            'request_status' => ServiceRequest::STATUS_APPROVED,
        ])->service_request_id,
        'project_manager_id' => $this->project->project_manager_id,
        'current_status_id' => ProjectStatus::idFor(ProjectStatus::COMPLETED),
    ]);
    rvReview($reviewed, 4, null, '2026-08-20 10:00');

    // Another customer's project and an unfinished one stay out.
    [, $other] = rvProject('Miguel', 'Cruz', 'Birthday', ProjectStatus::COMPLETED);
    rvReview($other, 5, 'Great', '2026-12-01 10:00');

    $this->actingAs($this->customer)->get(route('customer.reviews'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('customer/reviews')
            ->has('waiting', 1)
            ->where('waiting.0.projectId', $this->project->project_id)
            ->where('waiting.0.title', "Andrea's Wedding")
            ->where('waiting.0.startDate', '2026-12-12')
            ->where('reviewed.total', 1)
            ->where('reviewed.rows.0.title', "Andrea's Birthday")
            ->where('reviewed.rows.0.rating', 4)
            ->where('customerReviewsWaiting', 1));
});

test('the sidebar count drops once the project is rated', function () {
    $reviews = app(ProjectReviews::class);
    expect($reviews->waitingCount($this->customer->id))->toBe(1);

    $this->actingAs($this->customer)->post(rvUrl($this->project), ['rating' => 5]);

    expect($reviews->waitingCount($this->customer->id))->toBe(0);
});

test('only customers can open the Ratings & Reviews page', function () {
    $this->actingAs($this->pm)->get(route('customer.reviews'))->assertForbidden();
});
