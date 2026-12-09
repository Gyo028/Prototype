<?php

use App\Enums\Role;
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
use App\Mail\NoticeMail;
use Database\Seeders\ServiceAssetSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Project Manager > Proposal: reviewing the submitted version.
 *  - Approve saves the finalized quotation; the Owner reviews it next and is emailed.
 *  - Return for revision needs remarks and the next version's deadline.
 *  - An incomplete quotation cannot be approved.
 * Today is Saturday, Dec 5, 2026; the event is on Friday, Mar 5, 2027.
 */

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-12-05 10:00', 'Asia/Manila'));
    Mail::fake();
    $this->withoutVite();
    $this->seed(ServiceAssetSeeder::class);
    Storage::fake();

    $this->pm = User::factory()->create(['role' => Role::ProjectManager, 'name' => 'Paolo Reyes']);
    $manager = dpEmployee($this->pm, 'Project Manager', 'Paolo', 'Reyes');
    $this->designer = dpEmployee(User::factory()->create(['role' => Role::DesignSpecialist]), 'Design Specialist', 'Bianca', 'Cruz');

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
        'design_specialist_id' => $this->designer->employee_id,
        'design_assigned_at' => now()->subDays(5),
        'current_status_id' => ProjectStatus::idFor(ProjectStatus::DESIGNING),
        'customer_proceed_decision' => Project::DECISION_PROCEED,
        'ocular_visit_required' => false,
    ]);

    $this->proposal = pmDpProposal($this->project, $this->designer, 1);
});

afterEach(fn () => Carbon::setTestNow());

function dpEmployee(User $user, string $position, string $first, string $last): Employee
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

/** A submitted version with two quotation lines (₱150,000) and a 2D design file. */
function pmDpProposal(Project $project, Employee $designer, int $version, array $attributes = []): DesignProposal
{
    $proposal = DesignProposal::create([
        'project_id' => $project->project_id,
        'design_specialist_id' => $designer->employee_id,
        'version_number' => $version,
        'quotation_amount' => 150000,
        'status' => DesignProposal::STATUS_SUBMITTED,
        'submitted_at' => now()->subDay(),
    ] + $attributes);

    $proposal->items()->createMany([
        ['item_name' => 'Stage backdrop', 'description' => 'Fabric draping', 'quantity' => 1, 'unit' => 'set', 'unit_price' => 90000, 'subtotal' => 90000, 'sort_order' => 1],
        ['item_name' => 'Flower arch', 'description' => 'Fresh flowers', 'quantity' => 2, 'unit' => 'pc', 'unit_price' => 30000, 'subtotal' => 60000, 'sort_order' => 2],
    ]);

    Storage::put("design/v{$version}.pdf", 'pdf');
    $proposal->files()->create(['file_category' => DesignProposalFile::CATEGORY_2D, 'file_name' => "design-v{$version}.pdf", 'file_path' => "design/v{$version}.pdf", 'is_current' => true]);

    return $proposal;
}

function pmDpPage($test): array
{
    $project = null;
    $test->actingAs($test->pm)
        ->get(route('project-manager.projects.show', $test->project))
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$project) {
            $all = $page->toArray();
            $project = ($all['props'] ?? $all)['project'];
        });

    return $project;
}

function dpLines(DesignProposal $proposal): array
{
    return $proposal->items()->get()->map(fn ($i) => ['id' => 'item-'.$i->item_id, 'description' => $i->item_name, 'quantity' => $i->quantity, 'unitPrice' => (float) $i->unit_price])->all();
}

function dpDecide($test, string $decision, array $data)
{
    return $test->actingAs($test->pm)->patch(route("project-manager.projects.design-proposal.{$decision}", $test->project), $data);
}

test('the project page shows the submitted proposal with the designer\'s quotation lines', function () {
    $proposal = pmDpPage($this)['designProposal'];

    expect($proposal['version'])->toBe(1)
        ->and($proposal['status'])->toBe('Submitted')
        ->and($proposal['submittedBy'])->toBe('Bianca Cruz')
        ->and($proposal['files'][0]['category'])->toBe('2D design')
        ->and($proposal['quotation']['items'])->toHaveCount(2)
        ->and($proposal['quotation']['items'][1]['description'])->toBe('Flower arch')
        ->and($proposal['quotation']['discount'])->toBe(0)
        ->and($proposal['review'])->toBeNull()
        ->and($proposal['estimate'])->toEqual(['kind' => 'budget', 'amount' => 250000.0, 'min' => 100000.0, 'max' => 250000.0])
        ->and($proposal['suggestedDeadline'])->toBe('2026-12-09') // 3 working days
        ->and($proposal['previousReturn'])->toBeNull()
        ->and($proposal)->not->toHaveKey('layoutSnapshotUrl');
});

test('approving saves the finalized quotation and the decision; the Owner reviews next', function () {
    $lines = dpLines($this->proposal);
    $lines[0]['unitPrice'] = 95000;                                                       // price changed
    unset($lines[1]);                                                                     // line removed
    $lines[] = ['id' => 'item-new-1', 'description' => 'Entrance signage', 'quantity' => 1, 'unitPrice' => 8500]; // line added

    dpDecide($this, 'approve', ['remarks' => 'Looks good.', 'quotation' => ['items' => array_values($lines), 'discount' => 0]])
        ->assertSessionHasNoErrors();

    $this->proposal->refresh()->load('items');
    expect($this->proposal->pm_review_decision)->toBe(DesignProposal::APPROVED)
        ->and($this->proposal->pm_remarks)->toBe('Looks good.')
        ->and($this->proposal->pm_reviewed_at)->not->toBeNull()
        ->and((float) $this->proposal->quotation_amount)->toBe(103500.0)
        ->and($this->proposal->items->pluck('item_name')->all())->toBe(['Stage backdrop', 'Entrance signage'])
        ->and($this->proposal->items[0]->description)->toBe('Fabric draping'); // the designer's details are kept

    $page = pmDpPage($this)['designProposal'];
    expect($page['status'])->toBe('Awaiting Owner')
        ->and($page['review']['reviewedBy'])->toBe('Paolo Reyes');
});

test('the PM adds logistics and venue lines when finalizing; they come after the design and decor lines', function () {
    $lines = array_map(fn ($l) => $l + ['section' => 'decor'], dpLines($this->proposal));
    $lines[0]['unit'] = 'lot';
    // Sent first on purpose: the logistics lines are still saved after the decor lines.
    array_unshift($lines, ['id' => 'item-new-1', 'section' => 'logistics', 'description' => 'Venue ingress/egress fee', 'quantity' => 1, 'unit' => 'lot', 'unitPrice' => 5000]);
    $lines[] = ['id' => 'item-new-2', 'section' => 'logistics', 'description' => 'Trucking', 'quantity' => 2, 'unit' => 'trip', 'unitPrice' => 3500];

    dpDecide($this, 'approve', ['quotation' => ['items' => $lines, 'discount' => 0]])->assertSessionHasNoErrors();

    $items = $this->proposal->refresh()->items()->get();
    expect($items->pluck('section')->all())->toBe(['decor', 'decor', 'logistics', 'logistics'])
        ->and($items->pluck('item_name')->all())->toBe(['Stage backdrop', 'Flower arch', 'Venue ingress/egress fee', 'Trucking'])
        ->and($items->pluck('unit')->all())->toBe(['lot', 'pc', 'lot', 'trip']) // a unit left out keeps its own
        ->and((float) $this->proposal->quotation_amount)->toBe(162000.0);

    $page = pmDpPage($this)['designProposal'];
    expect($page['quotation']['items'][2])->toMatchArray(['section' => 'logistics', 'description' => 'Venue ingress/egress fee', 'unit' => 'lot']);
});

test('the logistics section may be empty, but design and decor needs a line', function () {
    $logistics = [['id' => 'item-new-1', 'section' => 'logistics', 'description' => 'Trucking', 'quantity' => 1, 'unit' => 'trip', 'unitPrice' => 3500]];
    dpDecide($this, 'approve', ['quotation' => ['items' => $logistics, 'discount' => 0]])->assertSessionHasErrors('quotation');

    dpDecide($this, 'approve', ['quotation' => ['items' => dpLines($this->proposal), 'discount' => 0]])->assertSessionHasNoErrors();
    expect($this->proposal->refresh()->items()->where('section', 'logistics')->count())->toBe(0);
});

test('a new version is offered the logistics lines of the last approved version', function () {
    $lines = dpLines($this->proposal);
    $lines[] = ['id' => 'item-new-1', 'section' => 'logistics', 'description' => 'Venue ingress/egress fee', 'quantity' => 1, 'unit' => 'lot', 'unitPrice' => 5000];
    dpDecide($this, 'approve', ['quotation' => ['items' => $lines, 'discount' => 0]])->assertSessionHasNoErrors();
    // The customer sent version 1 back; the designer submits version 2.
    $this->proposal->update(['customer_decision' => DesignProposal::REVISION_REQUESTED]);
    pmDpProposal($this->project, $this->designer, 2);

    $items = pmDpPage($this)['designProposal']['quotation']['items'];
    expect($items)->toHaveCount(3)
        ->and($items[2])->toMatchArray(['section' => 'logistics', 'description' => 'Venue ingress/egress fee', 'unit' => 'lot', 'unitPrice' => 5000.0])
        ->and($items[2]['id'])->toStartWith('carried-');
});

test('approving emails the Owner that a proposal is waiting', function () {
    User::factory()->create(['role' => Role::Owner, 'email' => 'owner@example.com']);

    dpDecide($this, 'approve', ['quotation' => ['items' => dpLines($this->proposal), 'discount' => 0]])->assertSessionHasNoErrors();

    Mail::assertSent(NoticeMail::class, fn (NoticeMail $m) => $m->hasTo('owner@example.com') && $m->heading === 'A design proposal is waiting for you'
        && $m->details['Quotation'] === '₱150,000.00');
});

test('a proposal cannot be approved while a price is missing', function () {
    $lines = dpLines($this->proposal);
    $lines[1]['unitPrice'] = 0;

    dpDecide($this, 'approve', ['quotation' => ['items' => $lines, 'discount' => 0]])->assertSessionHasErrors('quotation');

    expect($this->proposal->refresh()->pm_review_decision)->toBe(DesignProposal::PENDING)
        ->and((float) $this->proposal->quotation_amount)->toBe(150000.0);
});

test('a proposal cannot be approved with an empty quotation or a line without a description', function () {
    dpDecide($this, 'approve', ['quotation' => ['items' => [], 'discount' => 0]])->assertSessionHasErrors('quotation');

    $lines = dpLines($this->proposal);
    $lines[0]['description'] = '   ';
    dpDecide($this, 'approve', ['quotation' => ['items' => $lines, 'discount' => 0]])->assertSessionHasErrors('quotation');

    expect($this->proposal->refresh()->pm_review_decision)->toBe(DesignProposal::PENDING);
});

test('returning for revision needs remarks and the next deadline', function () {
    dpDecide($this, 'return', ['remarks' => '', 'deadline' => ''])->assertSessionHasErrors(['remarks', 'deadline']);
    dpDecide($this, 'return', ['remarks' => 'Change it.', 'deadline' => '2026-12-06'])->assertSessionHasErrors(['deadline' => 'The deadline cannot be on a Sunday.']);
    dpDecide($this, 'return', ['remarks' => 'Change it.', 'deadline' => '2026-12-05'])->assertSessionHasErrors(['deadline' => 'Give the Design Specialist at least 2 days.']);
    expect($this->proposal->refresh()->pm_review_decision)->toBe(DesignProposal::PENDING);

    // A revision may be due in 2 days.
    dpDecide($this, 'return', ['remarks' => 'Move the stage to the north wall.', 'deadline' => '2026-12-07'])->assertSessionHasNoErrors();

    $this->proposal->refresh();
    expect($this->proposal->pm_review_decision)->toBe(DesignProposal::REVISION_REQUESTED)
        ->and($this->proposal->pm_remarks)->toBe('Move the stage to the north wall.')
        ->and($this->project->refresh()->design_deadline->toDateString())->toBe('2026-12-07')
        ->and(pmDpPage($this)['designProposal']['status'])->toBe('Returned for Revision')
        ->and(pmDpPage($this)['assignment']['deadline']['date'])->toBe('2026-12-07');
});

test('a reviewed version cannot be reviewed again; the next version can', function () {
    dpDecide($this, 'return', ['remarks' => 'Change the colors.', 'deadline' => '2026-12-09']);
    dpDecide($this, 'approve', ['quotation' => ['items' => dpLines($this->proposal), 'discount' => 0]])->assertSessionHasErrors('remarks');

    $next = pmDpProposal($this->project, $this->designer, 2);
    $page = pmDpPage($this)['designProposal'];
    expect($page['version'])->toBe(2)
        ->and($page['previousReturn'])->toMatchArray(['version' => 1, 'by' => 'Paolo Reyes', 'remarks' => 'Change the colors.']);

    dpDecide($this, 'approve', ['quotation' => ['items' => dpLines($next), 'discount' => 0]])->assertSessionHasNoErrors();
    expect($next->refresh()->pm_review_decision)->toBe(DesignProposal::APPROVED)
        ->and($this->proposal->refresh()->pm_review_decision)->toBe(DesignProposal::REVISION_REQUESTED);
});

test('the page shows who sent a version back and when the customer approved', function () {
    $this->proposal->update([
        'pm_review_decision' => DesignProposal::APPROVED, 'pm_reviewed_at' => now(),
        'owner_review_decision' => DesignProposal::REVISION_REQUESTED, 'owner_remarks' => 'Use the brand colors.', 'owner_reviewed_at' => now(),
    ]);
    $page = pmDpPage($this)['designProposal'];
    expect($page['status'])->toBe('Returned for Revision')
        ->and($page['review']['reviewedBy'])->toBe('Owner')
        ->and($page['review']['remarks'])->toBe('Use the brand colors.');

    $this->proposal->update(['owner_review_decision' => DesignProposal::APPROVED]);
    expect(pmDpPage($this)['designProposal']['status'])->toBe('Awaiting Customer');

    $this->proposal->update(['customer_decision' => DesignProposal::APPROVED, 'decision_date' => now()]);
    expect(pmDpPage($this)['designProposal']['status'])->toBe('Approved');
});

test('nothing can be reviewed once the project has left Designing', function () {
    $this->project->update(['current_status_id' => ProjectStatus::idFor(ProjectStatus::CONTRACT)]);

    dpDecide($this, 'return', ['remarks' => 'Too late.', 'deadline' => '2026-12-09'])->assertSessionHasErrors('remarks');

    expect($this->proposal->refresh()->pm_review_decision)->toBe(DesignProposal::PENDING);
});

test('the project manager can open a proposal file; other roles cannot', function () {
    $file = $this->proposal->files()->first();

    $this->actingAs($this->pm)->get(route('project-manager.projects.design-proposal.file', [$this->project, $file]))->assertOk();
    $this->actingAs(User::factory()->create(['role' => Role::Customer]))
        ->get(route('project-manager.projects.design-proposal.file', [$this->project, $file]))
        ->assertForbidden();
});

test('returning for revision emails the Design Specialist the remarks and the deadline', function () {
    dpDecide($this, 'return', ['remarks' => 'Move the stage to the north wall.', 'deadline' => '2026-12-09'])->assertSessionHasNoErrors();

    Mail::assertSent(NoticeMail::class, fn (NoticeMail $m) => $m->hasTo('bianca@example.com') && $m->heading === 'A new revision cycle has begun'
        && $m->details['Revision remarks'] === 'Move the stage to the north wall.'
        && $m->details['Next version due'] === 'Wed, Dec 9, 2026');
});

test('the initial quotation of the preliminary layout is what the final total is compared with', function () {
    $this->project->serviceRequest->preliminaryLayout()->create(['total_initial_cost' => 180000, 'generated_at' => now()]);

    expect(pmDpPage($this)['designProposal']['estimate'])->toMatchArray(['kind' => 'initial', 'amount' => 180000.0]);
});

test('the page loads the same number of queries however many versions there are', function () {
    $count = function () {
        DB::flushQueryLog();
        DB::enableQueryLog();
        pmDpPage($this);
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    };

    $count(); // warm-up: one-time lookups are cached afterwards
    $one = $count();

    $this->proposal->update(['pm_review_decision' => DesignProposal::REVISION_REQUESTED]);
    foreach ([2, 3, 4] as $v) {
        $p = pmDpProposal($this->project, $this->designer, $v);
        if ($v < 4) {
            $p->update(['pm_review_decision' => DesignProposal::REVISION_REQUESTED]);
        }
    }

    expect($count())->toBe($one);
});


test('the finalized quotation can be downloaded as a PDF once the PM approves it', function () {
    $url = route('project-manager.projects.design-proposal.quotation', $this->project);

    expect(pmDpPage($this)['designProposal']['quotationPdfUrl'])->toBeNull();
    $this->actingAs($this->pm)->get($url)->assertNotFound();

    dpDecide($this, 'approve', ['quotation' => ['items' => dpLines($this->proposal), 'discount' => 0]])->assertSessionHasNoErrors();

    expect(pmDpPage($this)['designProposal']['quotationPdfUrl'])->toBe("/project-manager/projects/{$this->project->project_id}/design-proposal/quotation");
    $response = $this->actingAs($this->pm)->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($response->headers->get('Content-Disposition'))->toContain($this->project->fresh()->project_code.'-Quotation-v1.pdf');
});

test('other roles cannot download the quotation PDF', function () {
    dpDecide($this, 'approve', ['quotation' => ['items' => dpLines($this->proposal), 'discount' => 0]]);

    $this->actingAs(User::factory()->create(['role' => Role::Customer]))
        ->get(route('project-manager.projects.design-proposal.quotation', $this->project))
        ->assertForbidden();
});