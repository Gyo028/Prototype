<?php

use App\Enums\Role;
use App\Mail\NoticeMail;
use App\Models\Customer;
use App\Models\DesignProposal;
use App\Models\DesignProposalFile;
use App\Models\Employee;
use App\Models\EmployeePosition;
use App\Models\EventType;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\ServiceRequest;
use App\Models\User;
use Database\Seeders\ServiceAssetSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Owner review of the design proposal (Project Manager → Owner → customer;
 * a return goes back to the Design Specialist). Decided with the user: a sidebar page,
 * read-only quotation, approve (remarks optional) or return (remarks required, emails the designer).
 */

beforeEach(function () {
    $this->withoutVite();
    $this->seed(ServiceAssetSeeder::class);
    Storage::fake();
    Mail::fake();

    $this->owner = User::factory()->create(['role' => Role::Owner, 'name' => 'Grace Ann']);
    $pmUser = User::factory()->create(['role' => Role::ProjectManager, 'name' => 'Paolo Reyes']);
    $manager = orEmployee($pmUser, 'Project Manager', 'Paolo', 'Reyes');
    $designer = orEmployee(User::factory()->create(['role' => Role::DesignSpecialist]), 'Design Specialist', 'Bianca', 'Cruz');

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

function orEmployee(User $user, string $position, string $first, string $last): Employee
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

function orDecide($test, string $decision, ?string $remarks)
{
    return $test->actingAs($test->owner)->patch(route("owner.design-proposals.{$decision}", $test->project), ['remarks' => $remarks]);
}

test('the list shows the versions the PM approved that wait for the Owner', function () {
    $this->actingAs($this->owner)->get(route('owner.design-proposals.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('owner/design-proposals')
            ->has('proposals', 1)
            ->where('proposals.0.title', 'Wedding')
            ->where('proposals.0.customer', 'Andrea Santos')
            ->where('proposals.0.version', 1));
});

test('a version the PM has not approved is not listed and cannot be opened', function () {
    $this->proposal->update(['pm_review_decision' => DesignProposal::PENDING]);

    $this->actingAs($this->owner)->get(route('owner.design-proposals.index'))
        ->assertInertia(fn (Assert $page) => $page->has('proposals', 0));
    $this->actingAs($this->owner)->get(route('owner.design-proposals.show', $this->project))->assertNotFound();
});

test('the review page shows the files, the read-only quotation and the PM review', function () {
    $this->actingAs($this->owner)->get(route('owner.design-proposals.show', $this->project))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('owner/design-proposal-show')
            ->where('proposal.status', 'Waiting for your review')
            ->where('proposal.submittedBy', 'Bianca Cruz')
            ->has('proposal.quotation.items', 2)
            ->where('proposal.pmReview.remarks', 'Prices checked.')
            ->where('proposal.files.0.category', '2D design'));

    $this->actingAs($this->owner)->get(route('owner.design-proposals.file', [$this->project, $this->file]))->assertOk();
});

test('approving makes the version visible to the customer', function () {
    orDecide($this, 'approve', null)->assertSessionHasNoErrors()->assertRedirect(route('owner.design-proposals.index'));

    $this->proposal->refresh();
    expect($this->proposal->owner_review_decision)->toBe(DesignProposal::APPROVED)
        ->and($this->proposal->owner_reviewed_at)->not->toBeNull()
        ->and($this->proposal->isVisibleToCustomer())->toBeTrue();
    Mail::assertSent(NoticeMail::class, fn (NoticeMail $m) => $m->heading === 'Your design proposal is ready' && $m->details['Version'] === '1');
});

test('returning needs remarks, sends it back and emails the Design Specialist', function () {
    orDecide($this, 'return', '  ')->assertSessionHasErrors('remarks');
    expect($this->proposal->refresh()->owner_review_decision)->toBe(DesignProposal::PENDING);

    orDecide($this, 'return', 'Use warmer lighting on the stage.')->assertSessionHasNoErrors();

    $this->proposal->refresh();
    expect($this->proposal->owner_review_decision)->toBe(DesignProposal::REVISION_REQUESTED)
        ->and($this->proposal->owner_remarks)->toBe('Use warmer lighting on the stage.')
        ->and($this->proposal->isVisibleToCustomer())->toBeFalse();

    // The next version is due in 3 working days, set automatically.
    $due = App\Services\DesignDeadlines::workingDaysFromToday(3)->toDateString();
    expect($this->project->refresh()->design_deadline->toDateString())->toBe($due);
    Mail::assertSent(NoticeMail::class, fn (NoticeMail $m) => $m->hasTo('bianca@example.com')
        && $m->lines[0] === 'The Owner returned your design proposal for revision. Please revise and resubmit it.'
        && $m->details['Next version due'] === Illuminate\Support\Carbon::parse($due)->format('D, M j, Y'));
});

test('a reviewed version cannot be reviewed again, and other roles cannot open the page', function () {
    orDecide($this, 'approve', null);
    orDecide($this, 'return', 'Too late.')->assertSessionHasErrors('remarks');

    $this->actingAs(User::factory()->create(['role' => Role::ProjectManager]))
        ->get(route('owner.design-proposals.index'))
        ->assertForbidden();
});