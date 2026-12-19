<?php

use App\Enums\Role;
use App\Mail\CustomerActionMail;
use App\Mail\NoticeMail;
use App\Models\Billing;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\EmployeePosition;
use App\Models\EventType;
use App\Models\Payment;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\InAppNotifications;
use App\Services\ProjectNotices;
use App\Services\StaffNotifier;
use Database\Seeders\ServiceAssetSeeder;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * In-app notifications: every email to a person with an account leaves the same notice in
 * the app; the Bookkeeper gets payments received and projects closed; the Technical Admin
 * is told when an email fails. Each person sees, opens and archives only their own.
 */

beforeEach(function () {
    $this->withoutVite();
    $this->seed(ServiceAssetSeeder::class);
    Mail::fake();

    $this->customerUser = User::factory()->create(['role' => Role::Customer, 'email' => 'andrea@example.com']);
    $customer = Customer::create([
        'user_id' => $this->customerUser->id,
        'first_name' => 'Andrea',
        'last_name' => 'Santos',
        'contact_number' => uniqueMobile(),
    ]);
    $request = ServiceRequest::create([
        'customer_id' => $customer->customer_id,
        'request_type' => ServiceRequest::TYPE_STANDARD,
        'event_type_id' => EventType::where('event_type_name', 'Wedding')->value('event_type_id'),
        'request_date' => '2026-10-01',
        'start_date' => '2027-01-24',
        'end_date' => '2027-01-24',
        'event_start_time' => '14:00',
        'event_end_time' => '22:00',
        'venue' => 'Garden Pavilion, Tagaytay',
        'guest_count' => 150,
        'budget_min' => 100000,
        'budget_max' => 250000,
        'request_status' => ServiceRequest::STATUS_APPROVED,
    ]);
    $manager = Employee::create([
        'position_id' => EmployeePosition::where('position_name', 'Project Manager')->value('position_id'),
        'first_name' => 'Paolo',
        'last_name' => 'Reyes',
        'contact_number' => '09181112222',
        'email' => 'pm@example.com',
    ]);
    $this->project = Project::create([
        'service_request_id' => $request->service_request_id,
        'project_manager_id' => $manager->employee_id,
        'current_status_id' => ProjectStatus::idFor(ProjectStatus::FABRICATING),
    ])->fresh();

    $this->bookkeeper = User::factory()->create(['role' => Role::Bookkeeper, 'name' => 'Bea Bookkeeper']);
    $this->admin = User::factory()->create(['role' => Role::TechnicalAdmin]);
});

function ntMail(): NoticeMail
{
    return new NoticeMail(
        subjectLine: 'Your design proposal is ready',
        heading: 'Your design proposal is ready',
        greeting: 'Hi Andrea,',
        lines: ['version 2 of the design is ready for your review.'],
    );
}

function ntPayment(Project $project, float $amount, string $method = Payment::METHOD_QR_PH): array
{
    $bill = Billing::create([
        'project_id' => $project->project_id,
        'amount' => $amount,
        'billing_type' => Billing::TYPE_RESERVATION_FEE,
        'issued_at' => now()->subDays(3),
        'due_date' => now()->addDays(4)->toDateString(),
        'status' => Billing::STATUS_PAID,
    ]);
    $payment = $bill->payments()->create([
        'amount_paid' => $amount,
        'payment_reference' => '7731 0092 1188',
        'payment_date' => now(),
        'submitted_at' => now(),
        'payment_method' => $method,
        'status' => Payment::STATUS_VERIFIED,
    ]);

    return [$bill, $payment];
}

/* ---------------- Recording ---------------- */

test('an email to the customer also leaves the notice in the app, opening the project', function () {
    ProjectNotices::toCustomer($this->project, ntMail());

    $n = $this->customerUser->notifications()->sole();
    expect($n->data)->toMatchArray([
        'title' => 'Your design proposal is ready',
        'body' => 'Version 2 of the design is ready for your review.',
        'url' => "/customer/projects/{$this->project->project_id}",
        'kind' => 'design',
    ]);
});

test('the Bookkeeper gets an email and a notice when a payment is received', function () {
    [$bill, $payment] = ntPayment($this->project, 25000);

    app(StaffNotifier::class)->paymentReceived($bill, $payment);

    Mail::assertQueued(CustomerActionMail::class, fn ($m) => $m->hasTo($this->bookkeeper->email) && str_starts_with($m->subjectLine, 'Payment verified'));
    $n = $this->bookkeeper->notifications()->sole();
    expect($n->data['title'])->toBe('A payment was received')
        ->and($n->data['url'])->toBe("/bookkeeper/projects/{$this->project->project_id}")
        ->and($n->data['kind'])->toBe('payment');
});

test('a cancelled project reaches the Bookkeeper only when money or costs were recorded', function () {
    app(StaffNotifier::class)->projectClosed($this->project, false, 'Client cancelled.');
    expect($this->bookkeeper->notifications()->count())->toBe(0);

    ntPayment($this->project, 25000);
    app(StaffNotifier::class)->projectClosed($this->project, false, 'Client cancelled.');
    expect($this->bookkeeper->notifications()->sole()->data['title'])->toBe('A project was cancelled');
});

test('a completed project always reaches the Bookkeeper', function () {
    app(StaffNotifier::class)->projectClosed($this->project, true);

    expect($this->bookkeeper->notifications()->sole()->data['title'])->toBe('A project was completed');
});

test('the Technical Admin is told when an email fails', function () {
    Mail::shouldReceive('to')->andThrow(new RuntimeException('SMTP down'));

    expect(ProjectNotices::send('andrea@example.com', ntMail()))->toBeFalse();

    $n = $this->admin->notifications()->sole();
    expect($n->data['title'])->toBe('An email could not be sent')
        ->and($n->data['body'])->toContain('andrea@example.com')
        ->and($n->data['kind'])->toBe('system');
    // The customer still has the notice in the app.
    expect($this->customerUser->notifications()->count())->toBe(1);
});

test('inactive accounts get no notices', function () {
    $this->bookkeeper->forceFill(['account_status' => User::STATUS_DISABLED])->save();

    app(StaffNotifier::class)->projectClosed($this->project, true);

    expect($this->bookkeeper->fresh()->notifications()->count())->toBe(0);
});

/* ---------------- The page ---------------- */

test("the Notifications page lists the person's own notifications, newest first, with the unread count", function () {
    $notices = app(InAppNotifications::class);
    $notices->notify($this->customerUser, 'Older notice', null, '/customer/projects/1');
    $this->travel(1)->minutes();
    $notices->notify($this->customerUser, 'Newer notice', 'Details', '/customer/projects/1');
    $notices->notify($this->bookkeeper, 'Not theirs', null, null);

    $this->actingAs($this->customerUser)->get(route('customer.notifications'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('shared/notifications')
            ->where('filter', 'all')
            ->where('notifications.total', 2)
            ->where('notifications.rows.0.title', 'Newer notice')
            ->where('notifications.rows.0.read', false)
            ->where('notificationsUnread', 2));
});

test('every staff role has the page', function () {
    foreach ([$this->bookkeeper, $this->admin] as $user) {
        $section = str_replace('_', '-', $user->role->value);
        $this->actingAs($user)->get("/{$section}/notifications")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('shared/notifications')->where('notifications.total', 0));
    }
});

test('opening a notice marks it read and goes to its page', function () {
    app(InAppNotifications::class)->notify($this->customerUser, 'Payment verified', null, "/customer/projects/{$this->project->project_id}");
    $n = $this->customerUser->notifications()->sole();

    $this->actingAs($this->customerUser)->get(route('notifications.open', $n->id))
        ->assertRedirect("/customer/projects/{$this->project->project_id}");

    expect($n->fresh()->read_at)->not->toBeNull();
});

test("a person cannot open or archive someone else's notice", function () {
    app(InAppNotifications::class)->notify($this->bookkeeper, 'Not yours', null, '/bookkeeper/projects/1');
    $n = $this->bookkeeper->notifications()->sole();

    $this->actingAs($this->customerUser)->get(route('notifications.open', $n->id))->assertNotFound();
    $this->actingAs($this->customerUser)->patch(route('notifications.archive', $n->id))->assertNotFound();

    expect($n->fresh()->read_at)->toBeNull()->and($n->fresh()->archived_at)->toBeNull();
});

test('mark all as read, archive one and archive all read', function () {
    $notices = app(InAppNotifications::class);
    foreach (['One', 'Two', 'Three'] as $title) {
        $notices->notify($this->customerUser, $title, null, null);
    }
    $this->actingAs($this->customerUser);

    $first = $this->customerUser->notifications()->where('data->title', 'One')->first();
    $this->patch(route('notifications.archive', $first->id));
    expect($first->fresh()->archived_at)->not->toBeNull()->and($first->fresh()->read_at)->not->toBeNull();

    $this->post(route('notifications.read-all'));
    expect($notices->unreadCount($this->customerUser))->toBe(0);

    $this->post(route('notifications.archive-read'));
    $this->get(route('customer.notifications'))->assertInertia(fn (Assert $page) => $page->where('notifications.total', 0));
    $this->get(route('customer.notifications', ['filter' => 'archived']))->assertInertia(fn (Assert $page) => $page->where('notifications.total', 3));
});

test('the unread filter shows unread notices only', function () {
    $notices = app(InAppNotifications::class);
    $notices->notify($this->customerUser, 'Read one', null, null);
    $this->customerUser->notifications()->first()->markAsRead();
    $notices->notify($this->customerUser, 'Unread one', null, null);

    $this->actingAs($this->customerUser)->get(route('customer.notifications', ['filter' => 'unread']))
        ->assertInertia(fn (Assert $page) => $page->where('notifications.total', 1)->where('notifications.rows.0.title', 'Unread one'));
});

/* ---------------- Hand-offs without an email ---------------- */

test("the Owner's approval reaches the project's Project Manager and Design Specialist", function () {
    $pmUser = User::factory()->create(['role' => Role::ProjectManager]);
    $this->project->projectManager->update(['user_id' => $pmUser->id]);
    $dsUser = User::factory()->create(['role' => Role::DesignSpecialist]);
    $designer = Employee::create([
        'user_id' => $dsUser->id,
        'position_id' => EmployeePosition::where('position_name', 'Design Specialist')->value('position_id'),
        'first_name' => 'Bianca',
        'last_name' => 'Cruz',
        'contact_number' => '09181113333',
        'email' => 'designer@example.com',
    ]);
    $this->project->update(['design_specialist_id' => $designer->employee_id]);

    app(InAppNotifications::class)->proposalApprovedByOwner($this->project->fresh(), 2);

    expect($pmUser->notifications()->sole()->data)->toMatchArray([
        'title' => 'The Owner approved the design proposal',
        'body' => "Version 2 of the design for Andrea's Wedding was approved by the Owner and is now with the customer.",
        'url' => "/project-manager/projects/{$this->project->project_id}",
    ])
        ->and($dsUser->notifications()->sole()->data['url'])->toBe("/design-specialist/projects/{$this->project->project_id}");
});

test("the Owner's return for revision reaches the Project Manager, or every Project Manager when the project has none with an account", function () {
    $pmA = User::factory()->create(['role' => Role::ProjectManager]);
    $pmB = User::factory()->create(['role' => Role::ProjectManager]);

    app(InAppNotifications::class)->proposalReturnedByOwner($this->project, 'Use warmer lights.');

    foreach ([$pmA, $pmB] as $pm) {
        expect($pm->notifications()->sole()->data)->toMatchArray([
            'title' => 'The Owner returned the design proposal',
            'body' => "Andrea's Wedding: Use warmer lights.",
        ]);
    }
});

test('a new customer review reaches the Project Manager, opening Reviews', function () {
    $pmUser = User::factory()->create(['role' => Role::ProjectManager]);
    $this->project->projectManager->update(['user_id' => $pmUser->id]);
    $this->project->update(['current_status_id' => ProjectStatus::idFor(ProjectStatus::COMPLETED)]);

    $this->actingAs($this->customerUser)->post(route('customer.projects.review.store', $this->project), ['rating' => 5, 'text' => 'Lovely']);

    expect($pmUser->notifications()->sole()->data)->toMatchArray([
        'title' => 'A customer left a review',
        'body' => "Andrea's Wedding was rated 5 stars. The review can be featured on the website.",
        'url' => '/project-manager/reviews',
        'kind' => 'review',
    ]);
});
