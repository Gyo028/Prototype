<?php

use App\Enums\Role;
use App\Mail\NoticeMail;
use App\Models\Customer;
use App\Models\DesignProposal;
use App\Models\DesignProposalFile;
use App\Models\Employee;
use App\Models\EmployeePosition;
use App\Models\EventType;
use App\Models\AppointmentOutcome;
use App\Models\Billing;
use App\Models\Contract;
use App\Models\ProjectSchedule;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\ServiceRequest;
use App\Models\User;
use Database\Seeders\ServiceAssetSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * The Owner's pages: the dashboard (header only), the Projects table with who handles each
 * project, the read-only project page in the customer's layout (final details only, the
 * current step first), View project details, and the milestone calendar.
 */

beforeEach(function () {
    $this->withoutVite();
    $this->seed(ServiceAssetSeeder::class);
    Storage::fake();
    Mail::fake();

    $this->owner = User::factory()->create(['role' => Role::Owner, 'name' => 'Grace Ann']);
    $pmUser = User::factory()->create(['role' => Role::ProjectManager, 'name' => 'Paolo Reyes']);
    $manager = opEmployee($pmUser, 'Project Manager', 'Paolo', 'Reyes');
    $designer = opEmployee(User::factory()->create(['role' => Role::DesignSpecialist]), 'Design Specialist', 'Bianca', 'Cruz');

    $customer = Customer::create([
        'user_id' => User::factory()->create(['role' => Role::Customer])->id,
        'first_name' => 'Andrea',
        'last_name' => 'Santos',
        'contact_number' => '09171234567',
    ]);

    $request = ServiceRequest::create([
        'customer_id' => $customer->customer_id,
        'request_type' => ServiceRequest::TYPE_STANDARD,
        'event_type_id' => EventType::where('event_type_name', 'Wedding')->value('event_type_id'),
        'request_date' => now()->toDateString(),
        'start_date' => now()->addMonths(3)->toDateString(),
        'end_date' => now()->addMonths(3)->toDateString(),
        'event_start_time' => '14:00:00',
        'event_end_time' => '22:00:00',
        'venue' => 'Grand Palace Events Hall, Quezon City',
        'guest_count' => 150,
        'budget_min' => 100000,
        'budget_max' => 250000,
        'project_description' => 'Rustic garden wedding.',
        'request_status' => ServiceRequest::STATUS_APPROVED,
        'reviewed_at' => now(),
    ]);

    $this->project = Project::create([
        'service_request_id' => $request->service_request_id,
        'project_manager_id' => $manager->employee_id,
        'design_specialist_id' => $designer->employee_id,
        'design_assigned_at' => now()->subDays(5),
        'current_status_id' => ProjectStatus::idFor(ProjectStatus::DESIGNING),
        'customer_proceed_decision' => Project::DECISION_PROCEED,
        'ocular_visit_required' => false,
    ]);

    // Version 1, already approved by the Project Manager: waiting for the Owner.
    $this->proposal = DesignProposal::create([
        'project_id' => $this->project->project_id,
        'design_specialist_id' => $designer->employee_id,
        'version_number' => 1,
        'quotation_amount' => 150000,
        'status' => DesignProposal::STATUS_SUBMITTED,
        'submitted_at' => now()->subDays(2),
        'pm_review_decision' => DesignProposal::APPROVED,
        'pm_remarks' => 'Prices checked.',
        'pm_reviewed_at' => now()->subDay(),
    ]);
    $this->proposal->items()->createMany([
        ['item_name' => 'Stage backdrop', 'description' => 'Fabric draping', 'quantity' => 1, 'unit' => 'set', 'unit_price' => 90000, 'subtotal' => 90000, 'sort_order' => 1],
        ['item_name' => 'Flower arch', 'description' => 'Fresh flowers', 'quantity' => 2, 'unit' => 'pc', 'unit_price' => 30000, 'subtotal' => 60000, 'sort_order' => 2],
    ]);
    Storage::put('design/v1.pdf', 'pdf');
    $this->file = $this->proposal->files()->create(['file_category' => DesignProposalFile::CATEGORY_2D, 'file_name' => 'design-v1.pdf', 'file_path' => 'design/v1.pdf', 'is_current' => true]);
});

function opEmployee(User $user, string $position, string $first, string $last): Employee
{
    return Employee::create([
        'user_id' => $user->id,
        'position_id' => EmployeePosition::where('position_name', $position)->value('position_id'),
        'first_name' => $first,
        'last_name' => $last,
        'contact_number' => '0918'.random_int(1000000, 9999999),
        'email' => strtolower($first).'@example.com',
        'employee_status' => Employee::STATUS_ACTIVE,
    ]);
}


function opProps($test, string $url): array
{
    $props = [];
    $test->actingAs($test->owner)->get($url)->assertOk()
        ->assertInertia(function (Assert $page) use (&$props) {
            $all = $page->toArray();
            $props = $all['props'] ?? $all;
        });

    return $props;
}

function opSchedule(Project $p, string $type, string $start, string $end, string $status = ProjectSchedule::STATUS_CONFIRMED): ProjectSchedule
{
    return ProjectSchedule::create([
        'project_id' => $p->project_id,
        'schedule_type' => $type,
        'start_datetime' => $start,
        'end_datetime' => $end,
        'schedule_status' => $status,
    ]);
}

test('the dashboard and notifications show their header only for now', function () {
    $this->actingAs($this->owner)->get(route('owner.dashboard'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('owner/dashboard')->missing('projects')->missing('waiting'));
    $this->actingAs($this->owner)->get(route('owner.notifications'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('shared/notifications'));
});

test('the Projects table shows who handles each project and when it is the Owner\'s turn', function () {
    $row = opProps($this, route('owner.projects'))['projects'][0];

    expect($row['handledBy'])->toBe(['projectManager' => 'Paolo Reyes', 'designer' => 'Bianca Cruz'])
        ->and($row['attention'])->toBeTrue()
        ->and($row['next'])->toBe('Version 1 waits for your review');

    // Once the Owner approved it, the line is neutral again.
    $this->proposal->update(['owner_review_decision' => DesignProposal::APPROVED, 'owner_reviewed_at' => now()]);
    $row = opProps($this, route('owner.projects'))['projects'][0];
    expect($row['attention'])->toBeFalse();
});

test('the project page shows only finished, approved or final details', function () {
    // A held consultation with its outcome: shown.
    $held = opSchedule($this->project, ProjectSchedule::TYPE_CONSULTATION, now()->subDays(20)->format('Y-m-d 10:00:00'), now()->subDays(20)->format('Y-m-d 11:00:00'), ProjectSchedule::STATUS_COMPLETED);
    AppointmentOutcome::create(['schedule_id' => $held->schedule_id, 'notes' => 'Garden theme, 150 guests.', 'recorded_by' => $this->owner->id, 'recorded_at' => now()->subDays(20)]);
    // A consultation still booked: not shown.
    opSchedule($this->project, ProjectSchedule::TYPE_CONSULTATION, now()->addDays(3)->format('Y-m-d 10:00:00'), now()->addDays(3)->format('Y-m-d 11:00:00'));
    // A contract not yet verified: not shown.
    Contract::create(['project_id' => $this->project->project_id, 'version_number' => 1, 'status' => Contract::STATUS_ISSUED, 'issued_at' => now(), 'contract_file_path' => 'contracts/c1.pdf', 'contract_data' => []]);
    // The reservation fee, paid; a final bill, unpaid.
    Billing::create(['project_id' => $this->project->project_id, 'amount' => 25000, 'billing_type' => Billing::TYPE_RESERVATION_FEE, 'issued_at' => now()->subDays(18), 'due_date' => now()->subDays(11)->toDateString(), 'status' => Billing::STATUS_PAID]);
    Billing::create(['project_id' => $this->project->project_id, 'amount' => 125000, 'billing_type' => Billing::TYPE_FINAL_BILLING, 'issued_at' => now()->subDay(), 'due_date' => now()->addWeek()->toDateString(), 'status' => Billing::STATUS_ISSUED]);

    $props = opProps($this, route('owner.projects.show', $this->project));

    // The project is at the Proposal step: its part comes with the page, the others right after.
    expect($props['currentStep'])->toBe('design')
        ->and($props['project']['handledBy'])->toBe(['projectManager' => 'Paolo Reyes', 'designer' => 'Bianca Cruz'])
        ->and($props)->toHaveKey('proposal')
        ->and($props)->not->toHaveKey('consultation')
        ->and($props)->not->toHaveKey('bills')
        ->and(collect($props['steps'])->pluck('state', 'key')->all())->toMatchArray([
            'consultation' => 'done', 'ocular_visit' => 'skipped', 'design' => 'current', 'contract' => 'locked',
        ]);

    $this->actingAs($this->owner)->get(route('owner.projects.show', $this->project))
        ->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload
            ->where('consultation.summary', 'Garden theme, 150 guests.')
            ->where('consultation.date', now()->subDays(20)->toDateString())
            ->where('siteAssessment', null)
            ->where('contract', null)
            ->where('bills.billed', fn ($v) => (float) $v === 150000.0)
            ->where('bills.paid', fn ($v) => (float) $v === 25000.0)
            ->where('bills.unpaid', fn ($v) => (float) $v === 125000.0)
            ->where('bills.items.0.kind', 'reservation_fee')));
});

test('View project details opens the original request, read-only', function () {
    $this->actingAs($this->owner)->get(route('owner.projects.request', $this->project))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('owner/project-request')
            ->where('request.venue', 'Grand Palace Events Hall, Quezon City')
            ->where('decision.status', 'approved')
            ->where('backTo.href', '/owner/projects/'.$this->project->project_id));
});

test('the calendar shows every milestone of the month, without cancelled bookings or projects', function () {
    $month = now()->addMonth()->startOfMonth();
    $day = fn (int $d, string $time = '10:00:00') => $month->copy()->addDays($d)->format("Y-m-d {$time}");

    opSchedule($this->project, ProjectSchedule::TYPE_CONSULTATION, $day(2), $day(2, '11:00:00'));
    opSchedule($this->project, ProjectSchedule::TYPE_OCULAR_VISIT, $day(4, '09:00:00'), $day(4, '11:00:00'));
    opSchedule($this->project, ProjectSchedule::TYPE_FABRICATION, $day(8, '00:00:00'), $day(12, '23:59:00'));
    opSchedule($this->project, ProjectSchedule::TYPE_INSTALLATION, $day(13, '08:00:00'), $day(13, '18:00:00'));
    opSchedule($this->project, ProjectSchedule::TYPE_EVENT, $day(14, '14:00:00'), $day(14, '22:00:00'));
    opSchedule($this->project, ProjectSchedule::TYPE_CONSULTATION, $day(6), $day(6, '11:00:00'), ProjectSchedule::STATUS_CANCELLED);

    $props = opProps($this, route('owner.calendar').'?month='.$month->format('Y-m'));
    $byType = collect($props['milestones'])->groupBy('type')->map->count()->all();

    expect($props['month'])->toBe($month->format('Y-m'))
        // Egress (pull-out) shows on the event's last day once installation is scheduled.
        ->and($byType)->toBe(['consultation' => 1, 'ocular' => 1, 'fabrication' => 1, 'installation' => 1, 'event' => 1, 'egress' => 1])
        ->and(collect($props['milestones'])->firstWhere('type', 'egress')['startDate'])->toBe($month->copy()->addDays(14)->toDateString())
        ->and(collect($props['milestones'])->firstWhere('type', 'consultation')['time'])->toBe('10:00')
        ->and(collect($props['milestones'])->firstWhere('type', 'fabrication')['endDate'])->toBe($month->copy()->addDays(12)->toDateString());

    // Another month shows none of them.
    expect(opProps($this, route('owner.calendar').'?month='.$month->copy()->addMonths(3)->format('Y-m'))['milestones'])->toBe([]);

    // A cancelled project disappears.
    $this->project->update(['current_status_id' => ProjectStatus::idFor(ProjectStatus::CANCELLED)]);
    expect(opProps($this, route('owner.calendar').'?month='.$month->format('Y-m'))['milestones'])->toBe([]);
});

test('only the Owner can open these pages', function () {
    $pm = User::factory()->create(['role' => Role::ProjectManager]);

    foreach ([route('owner.projects'), route('owner.projects.show', $this->project), route('owner.projects.request', $this->project), route('owner.calendar'), route('owner.dashboard')] as $url) {
        $this->actingAs($pm)->get($url)->assertForbidden();
    }
});
