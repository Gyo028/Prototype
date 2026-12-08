<?php

use App\Enums\Role;
use App\Mail\CustomerActionMail;
use App\Models\Billing;
use App\Models\Customer;
use App\Models\DesignProposal;
use App\Models\Employee;
use App\Models\EmployeePosition;
use App\Models\EventType;
use App\Models\Payment;
use App\Models\Project;
use App\Models\ProjectSchedule;
use App\Models\ProjectStatus;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\StaffNotifier;
use Database\Seeders\ServiceAssetSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;

/*
 * Emails to the staff member responsible when a customer does something
 * (App\Services\StaffNotifier). "Today" is Monday, Nov 16, 2026 (Manila), the day the
 * request was approved, so its consultation booking week runs to Monday, Nov 23.
 */

beforeEach(function () {
    $this->withoutVite();
    $this->seed(ServiceAssetSeeder::class);
    Carbon::setTestNow(Carbon::parse('2026-11-16 10:00', 'Asia/Manila'));
    Mail::fake();

    $user = User::factory()->create(['role' => Role::Customer]);
    $this->customerUser = $user;
    $this->customer = Customer::create(['user_id' => $user->id, 'first_name' => 'Andrea', 'last_name' => 'Santos', 'contact_number' => uniqueMobile()]);

    [$this->pmUser, $this->pm] = seStaff(Role::ProjectManager, 'Project Manager', 'Paolo');
    $this->project = seProject($this->customer, $this->pm);
});

afterEach(fn () => Carbon::setTestNow());

/** A staff member with a login account. @return array{0: User, 1: Employee} */
function seStaff(Role $role, string $position, string $firstName, string $status = User::STATUS_ACTIVE): array
{
    $user = User::factory()->create(['role' => $role, 'name' => "{$firstName} Staff"]);
    $user->forceFill(['account_status' => $status])->save();

    $employee = Employee::create([
        'user_id' => $user->id,
        'position_id' => EmployeePosition::where('position_name', $position)->value('position_id')
            ?? EmployeePosition::query()->value('position_id'),
        'first_name' => $firstName,
        'last_name' => 'Staff',
        'contact_number' => uniqueMobile(),
        'email' => $user->email,
        'employee_status' => Employee::STATUS_ACTIVE,
    ]);

    return [$user, $employee];
}

function seProject(Customer $customer, Employee $pm, ?Employee $designer = null): Project
{
    $request = ServiceRequest::create([
        'customer_id' => $customer->customer_id,
        'request_type' => ServiceRequest::TYPE_STANDARD,
        'event_type_id' => EventType::where('event_type_name', 'Wedding')->value('event_type_id'),
        'request_date' => '2026-11-10',
        'start_date' => '2027-01-16',
        'end_date' => '2027-01-16',
        'event_start_time' => '14:00',
        'event_end_time' => '22:00',
        'venue' => 'Garden Pavilion, Tagaytay',
        'guest_count' => 150,
        'budget_min' => 250000,
        'budget_max' => 500000,
        'request_status' => ServiceRequest::STATUS_APPROVED,
    ]);

    return Project::create([
        'service_request_id' => $request->service_request_id,
        'project_manager_id' => $pm->employee_id,
        'design_specialist_id' => $designer?->employee_id,
        'current_status_id' => ProjectStatus::idFor(ProjectStatus::CONSULTATION),
    ]);
}

test('booking a consultation emails the project\'s Project Manager only', function () {
    [$otherPm] = seStaff(Role::ProjectManager, 'Project Manager', 'Olivia');

    $this->actingAs($this->customerUser)
        ->post("/customer/projects/{$this->project->project_id}/consultation", ['date' => '2026-11-23', 'time' => '09:00', 'meetingMode' => 'online'])
        ->assertSessionHasNoErrors();

    Mail::assertQueued(CustomerActionMail::class, 1);
    Mail::assertQueued(CustomerActionMail::class, fn (CustomerActionMail $m) => $m->hasTo($this->pmUser->email)
        && str_starts_with($m->subjectLine, 'Consultation booked · ')
        && $m->heading === 'Andrea booked a consultation'
        && $m->recipientName === 'Paolo'
        && str_ends_with($m->url, "/project-manager/projects/{$this->project->project_id}"));
    Mail::assertNotQueued(CustomerActionMail::class, fn (CustomerActionMail $m) => $m->hasTo($otherPm->email));
});

test("the evening before, the Project Manager is reminded with the customer's number", function () {
    $this->actingAs($this->customerUser)
        ->post("/customer/projects/{$this->project->project_id}/consultation", ['date' => '2026-11-23', 'time' => '09:00', 'meetingMode' => 'online'])
        ->assertSessionHasNoErrors();

    Carbon::setTestNow(Carbon::parse('2026-11-22 18:00', 'Asia/Manila'));
    expect(app(App\Services\ConsultationReminders::class)->sendForTomorrow())->toBe(1);

    Mail::assertQueued(CustomerActionMail::class, fn (CustomerActionMail $m) => $m->hasTo($this->pmUser->email)
        && str_starts_with($m->subjectLine, 'Consultation tomorrow, 9:00 AM · ')
        && $m->heading === 'Consultation with Andrea tomorrow'
        && in_array(['Meeting link', 'Not sent yet'], $m->rows, true)
        && in_array(["Customer's number", $this->customer->contact_number], $m->rows, true));
});

test('rescheduling and cancelling include the old date and the customer\'s reason', function () {
    $url = "/customer/projects/{$this->project->project_id}/consultation";
    $this->actingAs($this->customerUser)->post($url, ['date' => '2026-11-23', 'time' => '09:00', 'meetingMode' => 'online']);
    $this->actingAs($this->customerUser)->patch("{$url}/reschedule", ['date' => '2026-11-21', 'time' => '14:00', 'meetingMode' => 'online', 'reason' => 'Out of town that day'])
        ->assertSessionHasNoErrors();
    $this->actingAs($this->customerUser)->patch("{$url}/cancel", ['reason' => 'We need to talk as a family first'])
        ->assertSessionHasNoErrors();

    Mail::assertQueued(CustomerActionMail::class, 3);
    Mail::assertQueued(CustomerActionMail::class, fn (CustomerActionMail $m) => str_starts_with($m->subjectLine, 'Consultation rescheduled')
        && $m->quote === 'Out of town that day'
        && $m->rows[0] === ['Was', 'Mon, Nov 23, 2026 · 9:00 AM – 10:00 AM']);
    Mail::assertQueued(CustomerActionMail::class, fn (CustomerActionMail $m) => str_starts_with($m->subjectLine, 'Consultation cancelled')
        && $m->quote === 'We need to talk as a family first');
});

test('a Project Manager without a login account, or with a disabled one, is skipped and the action still works', function () {
    $this->pmUser->forceFill(['account_status' => User::STATUS_DISABLED])->save();

    $this->actingAs($this->customerUser)
        ->post("/customer/projects/{$this->project->project_id}/consultation", ['date' => '2026-11-23', 'time' => '09:00', 'meetingMode' => 'online'])
        ->assertSessionHasNoErrors();

    expect($this->project->schedules()->where('schedule_type', ProjectSchedule::TYPE_CONSULTATION)->count())->toBe(1);
    Mail::assertNothingQueued();
});

test('emails go to the employee email on the Employees page, not the login email', function () {
    $this->pm->update(['email' => 'paolo.work@gr3atas.test']);

    $this->actingAs($this->customerUser)
        ->post("/customer/projects/{$this->project->project_id}/consultation", ['date' => '2026-11-23', 'time' => '09:00', 'meetingMode' => 'online']);

    Mail::assertQueued(CustomerActionMail::class, 1);
    Mail::assertQueued(CustomerActionMail::class, fn (CustomerActionMail $m) => $m->hasTo('paolo.work@gr3atas.test'));
    Mail::assertNotQueued(CustomerActionMail::class, fn (CustomerActionMail $m) => $m->hasTo($this->pmUser->email));
});

test('an archived employee gets no email', function () {
    $this->pm->update(['employee_status' => Employee::STATUS_INACTIVE]);

    app(StaffNotifier::class)->requestSubmitted($this->project->serviceRequest);

    Mail::assertNothingQueued();
});

test('a new request emails every active Project Manager', function () {
    [$second] = seStaff(Role::ProjectManager, 'Project Manager', 'Olivia');
    [$disabled] = seStaff(Role::ProjectManager, 'Project Manager', 'Dina', User::STATUS_DISABLED);
    [$designer] = seStaff(Role::DesignSpecialist, 'Design Specialist', 'Dante');

    app(StaffNotifier::class)->requestSubmitted($this->project->serviceRequest);

    Mail::assertQueued(CustomerActionMail::class, 2);
    foreach ([$this->pmUser, $second] as $pm) {
        Mail::assertQueued(CustomerActionMail::class, fn (CustomerActionMail $m) => $m->hasTo($pm->email)
            && str_starts_with($m->subjectLine, 'New request · ')
            && str_contains($m->url, '/project-manager/service-requests/'));
    }
    foreach ([$disabled, $designer] as $other) {
        Mail::assertNotQueued(CustomerActionMail::class, fn (CustomerActionMail $m) => $m->hasTo($other->email));
    }
});

test('a revision request emails the Design Specialist (to act) and the Project Manager, with the comments', function () {
    [$designerUser, $designer] = seStaff(Role::DesignSpecialist, 'Design Specialist', 'Dante');
    $this->project->update(['design_specialist_id' => $designer->employee_id]);
    $proposal = (new DesignProposal)->forceFill(['version_number' => 2, 'quotation_amount' => 210400]);

    app(StaffNotifier::class)->revisionRequested($this->project->fresh(), $proposal, 'Make the backdrop white, please.');

    Mail::assertQueued(CustomerActionMail::class, 2);
    Mail::assertQueued(CustomerActionMail::class, fn (CustomerActionMail $m) => $m->hasTo($designerUser->email)
        && $m->kicker === 'Action needed · Proposal'
        && $m->quote === 'Make the backdrop white, please.'
        && str_ends_with($m->url, "/design-specialist/projects/{$this->project->project_id}"));
    Mail::assertQueued(CustomerActionMail::class, fn (CustomerActionMail $m) => $m->hasTo($this->pmUser->email) && $m->kicker === 'Proposal');
});

test('an approved proposal without a Design Specialist only emails the Project Manager', function () {
    $proposal = (new DesignProposal)->forceFill(['version_number' => 1, 'quotation_amount' => 150000]);

    app(StaffNotifier::class)->proposalApproved($this->project, $proposal);

    Mail::assertQueued(CustomerActionMail::class, 1);
    Mail::assertQueued(CustomerActionMail::class, fn (CustomerActionMail $m) => $m->hasTo($this->pmUser->email));
});

test('the payment email shows the bill, amount and reference, and renders in the app layout', function () {
    $billing = (new Billing)->forceFill(['billing_type' => Billing::TYPE_FINAL_BILLING, 'amount' => 185400]);
    $billing->setRelation('project', $this->project);
    $payment = (new Payment)->forceFill(['amount_paid' => 185400, 'payment_reference' => '77812290', 'payment_date' => '2026-11-29']);

    app(StaffNotifier::class)->paymentSent($billing, $payment);

    Mail::assertQueued(CustomerActionMail::class, function (CustomerActionMail $m) {
        $html = $m->render();

        expect($m->rows)->toContain(['Bill', 'Final bill'], ['Amount', '₱185,400'], ['Paid with', 'QR Ph · ref 77812290'])
            ->and($html)->toContain('Hi Paolo,')
            ->and($html)->toContain('Review the payment')
            // The apostrophe is HTML-escaped in the email (you&#039;re).
            ->and($html)->toContain(e("You got this because you're the Project Manager of this project."));

        return true;
    });
});
