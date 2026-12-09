<?php

use App\Enums\Role;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\EmployeePosition;
use App\Models\EventType;
use App\Models\Project;
use App\Models\ProjectSchedule;
use App\Models\ProjectStatus;
use App\Models\ServiceRequest;
use App\Models\User;
use Database\Seeders\ServiceAssetSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Backlog #13: the Project Manager reviews service requests.
 *   1. Approving saves the decision and turns the request into a project ("Consultation").
 *   2. Rejecting without remarks is never saved.
 */

beforeEach(function () {
    $this->withoutVite();
    $this->seed(ServiceAssetSeeder::class);

    $this->pm = User::factory()->create(['role' => Role::ProjectManager]);
    $this->manager = Employee::create([
        'user_id' => $this->pm->id,
        'position_id' => EmployeePosition::where('position_name', 'Project Manager')->value('position_id'),
        'first_name' => 'Paolo',
        'last_name' => 'Reyes',
        'contact_number' => '09181112222',
        'email' => 'pm@example.com',
    ]);

    $customerUser = User::factory()->create(['role' => Role::Customer, 'email' => 'andrea@example.com']);
    $this->customer = Customer::create([
        'user_id' => $customerUser->id,
        'first_name' => 'Andrea',
        'last_name' => 'Santos',
        'contact_number' => '09171234567',
    ]);
});

function pmRequest(Customer $customer, array $overrides = []): ServiceRequest
{
    return ServiceRequest::create(array_merge([
        'customer_id' => $customer->customer_id,
        'request_type' => ServiceRequest::TYPE_STANDARD,
        'event_type_id' => EventType::where('event_type_name', 'Wedding')->value('event_type_id'),
        'request_date' => now()->toDateString(),
        'start_date' => now()->addMonths(2)->toDateString(),
        'end_date' => now()->addMonths(2)->toDateString(),
        'event_start_time' => '14:00:00',
        'event_end_time' => '22:00:00',
        'venue' => 'Grand Palace Events Hall, Quezon City',
        'guest_count' => 150,
        'budget_min' => 250000,
        'budget_max' => 500000,
        'project_description' => 'Rustic garden wedding.',
    ], $overrides));
}

/** @return array<string, mixed> */
function pmProps(Assert $page): array
{
    $all = $page->toArray();

    return $all['props'] ?? $all;
}

/* ---------- list and page ---------- */

test('the list shows every request, newest first', function () {
    $first = pmRequest($this->customer);
    $this->travel(1)->hours();
    $second = pmRequest($this->customer, [
        'request_type' => ServiceRequest::TYPE_CUSTOM,
        'event_type_id' => null,
        'project_title' => 'Christmas mall display',
        'event_start_time' => null,
        'event_end_time' => null,
        'guest_count' => null,
        'budget_min' => 500000,
        'budget_max' => null,
    ]);

    $this->actingAs($this->pm)
        ->get(route('project-manager.service-requests'))
        ->assertOk()
        ->assertInertia(function (Assert $page) use ($first, $second) {
            $requests = pmProps($page)['requests'];

            // Newest first, one light row per request; the full details are on the request page.
            expect($requests)->toHaveCount(2)
                ->and(collect($requests)->pluck('id')->all())->toBe([$second->service_request_id, $first->service_request_id])
                ->and(collect($requests)->firstWhere('id', $first->service_request_id)['title'])->toBe("Andrea's Wedding")
                ->and(collect($requests)->firstWhere('id', $first->service_request_id)['status'])->toBe('Pending')
                ->and(collect($requests)->firstWhere('id', $second->service_request_id)['title'])->toBe('Christmas mall display')
                ->and(collect($requests)->firstWhere('id', $second->service_request_id)['custom'])->toBeTrue()
                ->and($requests[0])->not->toHaveKey('budget');
        });
});

test('a request opens on its own page, laid out like the customer\'s', function () {
    $request = pmRequest($this->customer);

    $this->actingAs($this->pm)
        ->get(route('project-manager.service-requests.show', $request))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('project-manager/service-request-show')
            ->where('request.code', $request->fresh()->request_code)
            ->where('request.requestType', ServiceRequest::TYPE_STANDARD)
            ->where('request.startTime', '14:00')
            ->where('request.venue', 'Grand Palace Events Hall, Quezon City')
            // JSON turns 50000.0 into 50000, so compare the amounts as numbers.
            ->where('request.reservationFee', fn ($fee) => (float) $fee === $request->fresh()->reservationFee())
            ->where('customer.name', 'Andrea Santos')
            ->where('customer.email', 'andrea@example.com')
            ->where('customer.phone', '09171234567')
            ->where('decision', null)
            ->where('project', null)
            ->has('layout'));
});

test('the request page loads with a fixed number of queries', function () {
    $request = pmRequest($this->customer);
    $other = pmRequest($this->customer, ['project_description' => 'Another one.']);
    $this->actingAs($this->pm);

    // Warm-up: the first page load also runs one-time lookups that are cached afterwards.
    $this->get(route('project-manager.service-requests.show', $request))->assertOk();

    $count = function (ServiceRequest $r) {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('project-manager.service-requests.show', $r))->assertOk();
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $queries;
    };

    expect($count($other))->toBe($count($request));
});

test('an approved request shows who approved it and links to the project', function () {
    $request = pmRequest($this->customer);
    $this->actingAs($this->pm)->patch(route('project-manager.service-requests.approve', $request))->assertSessionHasNoErrors();
    $project = Project::query()->where('service_request_id', $request->service_request_id)->firstOrFail();

    $this->actingAs($this->pm)
        ->get(route('project-manager.service-requests.show', $request))
        ->assertInertia(fn (Assert $page) => $page
            ->where('decision.status', ServiceRequest::STATUS_APPROVED)
            ->where('decision.decidedBy', 'Paolo Reyes')
            ->where('decision.remarks', null)
            ->where('project.id', $project->project_id)
            ->where('project.code', $project->project_code));
});

test('a rejected request shows the remarks and has no project', function () {
    $request = pmRequest($this->customer);
    $this->actingAs($this->pm)
        ->patch(route('project-manager.service-requests.reject', $request), ['remarks' => 'The venue is outside our service area.'])
        ->assertSessionHasNoErrors();

    $this->actingAs($this->pm)
        ->get(route('project-manager.service-requests.show', $request))
        ->assertInertia(fn (Assert $page) => $page
            ->where('decision.status', ServiceRequest::STATUS_REJECTED)
            ->where('decision.remarks', 'The venue is outside our service area.')
            ->where('project', null));
});

test('a custom request opens with its dates and no layout', function () {
    $request = pmRequest($this->customer, [
        'request_type' => ServiceRequest::TYPE_CUSTOM,
        'event_type_id' => null,
        'project_title' => 'Christmas mall display',
        'end_date' => now()->addMonths(2)->addDays(10)->toDateString(),
        'event_start_time' => null,
        'event_end_time' => null,
        'guest_count' => null,
    ]);

    $this->actingAs($this->pm)
        ->get(route('project-manager.service-requests.show', $request))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('request.requestType', ServiceRequest::TYPE_CUSTOM)
            ->where('request.title', 'Christmas mall display')
            ->where('request.startTime', null)
            ->where('layout', null));
});

test('other roles cannot open the Project Manager service requests', function () {
    $customerUser = User::query()->where('email', 'andrea@example.com')->first();

    $this->actingAs($customerUser)
        ->get(route('project-manager.service-requests'))
        ->assertForbidden();
});

/* ---------- acceptance criterion 1: approve ---------- */

test('approving saves the decision and creates the project', function () {
    $request = pmRequest($this->customer);

    $this->actingAs($this->pm)
        ->patch(route('project-manager.service-requests.approve', $request), ['remarks' => 'Please book a consultation.'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $request->refresh();
    expect($request->request_status)->toBe(ServiceRequest::STATUS_APPROVED)
        ->and($request->pm_remarks)->toBe('Please book a consultation.')
        ->and($request->reviewed_at)->not->toBeNull();

    $project = Project::query()->where('service_request_id', $request->service_request_id)->first();
    expect($project)->not->toBeNull()
        ->and($project->project_manager_id)->toBe($this->manager->employee_id)
        ->and($project->status->status_name)->toBe(ProjectStatus::CONSULTATION)
        ->and($project->project_code)->toStartWith('PRJ-');

    $event = $project->eventSchedule;
    expect($event->schedule_status)->toBe(ProjectSchedule::STATUS_TENTATIVE)
        ->and($event->start_datetime->format('H:i'))->toBe('14:00');
});

test('approving without remarks is allowed', function () {
    $request = pmRequest($this->customer);

    $this->actingAs($this->pm)
        ->patch(route('project-manager.service-requests.approve', $request), ['remarks' => ''])
        ->assertSessionHasNoErrors();

    expect($request->fresh()->request_status)->toBe(ServiceRequest::STATUS_APPROVED)
        ->and($request->fresh()->pm_remarks)->toBeNull();
});

/* ---------- acceptance criterion 2: reject ---------- */

test('a rejection without remarks is not saved', function () {
    $request = pmRequest($this->customer);

    $this->actingAs($this->pm)
        ->patch(route('project-manager.service-requests.reject', $request), ['remarks' => '   '])
        ->assertSessionHasErrors('remarks');

    expect($request->fresh()->request_status)->toBe(ServiceRequest::STATUS_PENDING);
});

test('rejecting with remarks saves the decision and creates no project', function () {
    $request = pmRequest($this->customer);

    $this->actingAs($this->pm)
        ->patch(route('project-manager.service-requests.reject', $request), ['remarks' => 'The budget does not cover the services.'])
        ->assertSessionHasNoErrors();

    $request->refresh();
    expect($request->request_status)->toBe(ServiceRequest::STATUS_REJECTED)
        ->and($request->pm_remarks)->toBe('The budget does not cover the services.')
        ->and($request->project)->toBeNull();
});

/* ---------- already decided ---------- */

test('a decided request cannot be decided again', function () {
    $request = pmRequest($this->customer);
    $this->actingAs($this->pm)->patch(route('project-manager.service-requests.approve', $request));

    $this->actingAs($this->pm)
        ->patch(route('project-manager.service-requests.reject', $request), ['remarks' => 'Changed my mind.'])
        ->assertSessionHasErrors('remarks');

    expect($request->fresh()->request_status)->toBe(ServiceRequest::STATUS_APPROVED)
        ->and(Project::query()->where('service_request_id', $request->service_request_id)->count())->toBe(1);
});

/* ---------- fix list (Nov 27): #13 decision email, adviser revision G1 calendar ---------- */

test('the customer is emailed the decision', function () {
    Mail::fake();

    $approved = pmRequest($this->customer);
    $this->actingAs($this->pm)->patch(route('project-manager.service-requests.approve', $approved), ['remarks' => ''])->assertSessionHasNoErrors();
    $project = Project::query()->where('service_request_id', $approved->service_request_id)->firstOrFail();
    Mail::assertSent(App\Mail\RequestDecisionMail::class, fn (App\Mail\RequestDecisionMail $m) => $m->hasTo('andrea@example.com')
        && $m->approved
        && $m->rows[0] === ['Project', $project->project_code]
        && $m->buttonUrl === route('customer.projects.show', $project));

    $rejected = pmRequest($this->customer);
    $this->actingAs($this->pm)->patch(route('project-manager.service-requests.reject', $rejected), ['remarks' => 'Fully booked.'])->assertSessionHasNoErrors();
    Mail::assertSent(App\Mail\RequestDecisionMail::class, fn (App\Mail\RequestDecisionMail $m) => ! $m->approved
        && $m->remarks === 'Fully booked.'
        && $m->buttonUrl === route('customer.new-request'));
});

test('the decision email reads well: first name, headings and our team', function () {
    $approved = new App\Mail\RequestDecisionMail(
        approved: true, firstName: 'Bea', requestCode: 'REQ-S-26-0023',
        rows: [['Project', 'PRJ-S-26-0019'], ['Request', 'REQ-S-26-0023']],
        buttonText: 'Book my consultation', buttonUrl: 'http://localhost/customer/projects/19',
    );
    $approved->assertHasSubject('Your request has been approved · REQ-S-26-0023');
    $approved->assertSeeInHtml('Your request has been approved');
    $approved->assertSeeInHtml('Hi Bea,');
    $approved->assertSeeInHtml('our team reviewed your request and approved it');
    $approved->assertSeeInHtml('PRJ-S-26-0019');
    $approved->assertSeeInHtml('book your consultation');
    // Customer emails carry no links back to the website.
    $approved->assertSeeInHtml('open My Projects');
    $approved->assertDontSeeInHtml('http://localhost/customer');
    $approved->assertDontSeeInHtml('Button not working');

    $rejected = new App\Mail\RequestDecisionMail(
        approved: false, firstName: 'Bea', requestCode: 'REQ-S-26-0024',
        rows: [['Request', 'REQ-S-26-0024']],
        buttonText: 'Send a new request', buttonUrl: 'http://localhost/customer/new-request', remarks: 'Fully booked.',
    );
    $rejected->assertSeeInHtml('Remarks from our team');
    $rejected->assertSeeInHtml('Fully booked.');
    $rejected->assertDontSeeInHtml('book your consultation');
    $rejected->assertSeeInHtml('open New Service Request');
    $rejected->assertDontSeeInHtml('http://localhost/customer');
});

test('the calendar shows the milestones of approved projects and hides cancelled ones', function () {
    $request = pmRequest($this->customer);
    $this->actingAs($this->pm)->patch(route('project-manager.service-requests.approve', $request), ['remarks' => '']);
    $project = Project::query()->where('service_request_id', $request->service_request_id)->first();
    $month = $request->start_date->format('Y-m');

    $milestones = null;
    $this->actingAs($this->pm)->get(route('project-manager.calendar').'?month='.$month)->assertOk()
        ->assertInertia(function (Assert $page) use (&$milestones) {
            $all = $page->toArray();
            $milestones = ($all['props'] ?? $all)['milestones'];
        });
    expect($milestones)->toHaveCount(1)
        ->and($milestones[0]['type'])->toBe('event')
        ->and($milestones[0]['code'])->toBe($project->project_code)
        ->and($milestones[0]['startDate'])->toBe($request->start_date->toDateString());

    $project->update(['current_status_id' => ProjectStatus::idFor(ProjectStatus::CANCELLED)]);
    $this->actingAs($this->pm)->get(route('project-manager.calendar').'?month='.$month)
        ->assertInertia(fn (Assert $page) => $page->has('milestones', 0));
});

/* ---------- Dashboard and Billing & Payments ---------- */

test('the dashboard shows its header only for now', function () {
    $this->actingAs($this->pm)->get(route('project-manager.dashboard'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('project-manager/dashboard')->missing('projects')->missing('requests'));
});

test('the billing and payments page lists only projects that have bills', function () {
    $approved = pmRequest($this->customer);
    $this->actingAs($this->pm)->patch(route('project-manager.service-requests.approve', $approved), ['remarks' => '']);

    // Approved, but no reservation fee yet (that comes after the consultation).
    $this->actingAs($this->pm)->get(route('project-manager.billing-payments'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('project-manager/billing-payments')
            ->has('projects', 0));
});
test('customer emails say where to find the page instead of linking to the website', function () {
    $reminder = new App\Mail\CustomerNoticeMail(
        subjectLine: 'Book your consultation', tone: 'warning', badge: 'Reminder', heading: 'Book your consultation',
        firstName: 'Bea', intro: 'no consultation is booked yet.', rows: [['Project', 'PRJ-S-26-0019']],
        buttonText: 'Book my consultation', buttonUrl: 'http://localhost/customer/projects/19', why: 'You got this because you sent a service request.',
    );
    $reminder->assertSeeInHtml('Where to find it:');
    $reminder->assertSeeInHtml('open My Projects');
    $reminder->assertDontSeeInHtml('http://localhost/customer');

    $bill = new App\Mail\NoticeMail(subjectLine: 'Your bill', heading: 'Your bill', greeting: 'Hi Bea,',
        buttonText: 'Pay your bill', buttonUrl: 'http://localhost/customer/billing/4');
    $bill->assertSeeInHtml('open Billing & Payments');
    $bill->assertDontSeeInHtml('http://localhost/customer');

    // A staff page keeps its button.
    $staff = new App\Mail\NoticeMail(subjectLine: 'New work', heading: 'New work', greeting: 'Hi Ana,',
        buttonText: 'Open the project', buttonUrl: 'http://localhost/project-manager/projects/4');
    $staff->assertSeeInHtml('http://localhost/project-manager/projects/4');
    $staff->assertDontSeeInHtml('Where to find it:');
});
