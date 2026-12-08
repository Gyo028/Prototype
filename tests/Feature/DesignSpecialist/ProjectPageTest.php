<?php

use App\Enums\Role;
use App\Mail\CustomerActionMail;
use App\Models\AppointmentOutcome;
use App\Models\AppointmentOutcomeFile;
use App\Models\Customer;
use App\Models\DesignProposal;
use App\Models\DesignProposalFile;
use App\Models\Employee;
use App\Models\EmployeePosition;
use App\Models\EventType;
use App\Models\Project;
use App\Models\ProjectSchedule;
use App\Models\ProjectStatus;
use App\Models\ServiceRequest;
use App\Models\User;
use Database\Seeders\ServiceAssetSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Design Specialist > one project: (the brief) and  (Save draft /
 * Submit the design proposal). Decided with the user: one 2D file (PDF, JPG, PNG or DOCX),
 * an optional 3D file or link, 10 MB per file, a quotation with units, and Save draft.
 */

beforeEach(function () {
    $this->withoutVite();
    $this->seed(ServiceAssetSeeder::class);
    Storage::fake();
    Mail::fake();

    [$this->designerUser, $this->designer] = dppStaff(Role::DesignSpecialist, 'Design Specialist', 'Bianca');
    [$this->pmUser, $this->pm] = dppStaff(Role::ProjectManager, 'Project Manager', 'Paolo');

    $this->customer = Customer::create([
        'user_id' => User::factory()->create(['role' => Role::Customer])->id,
        'first_name' => 'Andrea',
        'last_name' => 'Santos',
        'contact_number' => uniqueMobile(),
    ]);

    $request = ServiceRequest::create([
        'customer_id' => $this->customer->customer_id,
        'request_type' => ServiceRequest::TYPE_STANDARD,
        'event_type_id' => EventType::where('event_type_name', 'Wedding')->value('event_type_id'),
        'request_date' => now()->toDateString(),
        'start_date' => now()->addMonths(3)->toDateString(),
        'end_date' => now()->addMonths(3)->toDateString(),
        'event_start_time' => '14:00:00',
        'event_end_time' => '22:00:00',
        'venue' => 'Garden Pavilion, Tagaytay',
        'guest_count' => 150,
        'budget_min' => 100000,
        'budget_max' => 250000,
        'project_description' => 'Rustic garden wedding.',
        'request_status' => ServiceRequest::STATUS_APPROVED,
        'reviewed_at' => now(),
    ]);
    $this->request = $request;

    $this->project = Project::create([
        'service_request_id' => $request->service_request_id,
        'project_manager_id' => $this->pm->employee_id,
        'design_specialist_id' => $this->designer->employee_id,
        'design_assigned_at' => now()->subDays(2),
        'design_deadline' => now()->addDays(10)->toDateString(),
        'current_status_id' => ProjectStatus::idFor(ProjectStatus::DESIGNING),
        'customer_proceed_decision' => Project::DECISION_PROCEED,
        'ocular_visit_required' => true,
    ]);
});

/** A staff member with a login account. @return array{0: User, 1: Employee} */
function dppStaff(Role $role, string $position, string $firstName): array
{
    $user = User::factory()->create(['role' => $role, 'name' => "{$firstName} Staff"]);

    $employee = Employee::create([
        'user_id' => $user->id,
        'position_id' => EmployeePosition::where('position_name', $position)->value('position_id'),
        'first_name' => $firstName,
        'last_name' => 'Staff',
        'contact_number' => uniqueMobile(),
        'email' => $user->email,
        'employee_status' => Employee::STATUS_ACTIVE,
    ]);

    return [$user, $employee];
}

function dppUrl($test, string $path = ''): string
{
    return "/design-specialist/projects/{$test->project->project_id}{$path}";
}

/** A complete version: a 2D file and two quotation lines. */
function dppComplete(array $extra = []): array
{
    return array_merge([
        'action' => 'submit',
        'design2d' => UploadedFile::fake()->create('design.pdf', 500, 'application/pdf'),
        'items' => [
            ['name' => 'Stage backdrop', 'quantity' => 1, 'unit' => 'set', 'unitPrice' => 85000],
            ['name' => 'Round table set', 'quantity' => 15, 'unit' => 'set', 'unitPrice' => 2000],
        ],
    ], $extra);
}

function dppSubmitted(Project $project, Employee $designer, int $version, array $decisions = []): DesignProposal
{
    return DesignProposal::create(array_merge([
        'project_id' => $project->project_id,
        'design_specialist_id' => $designer->employee_id,
        'version_number' => $version,
        'quotation_amount' => 100000,
        'status' => DesignProposal::STATUS_SUBMITTED,
        'submitted_at' => now()->subDay(),
    ], $decisions));
}

/* ---------------- The page and the brief ---------------- */

test('the page sends the header and the Proposal tab, and no brief until a tab asks', function () {
    $this->actingAs($this->designerUser)->get(dppUrl($this))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('design-specialist/project-show')
            ->where('project.title', "Andrea's Wedding")
            ->where('project.customer', 'Andrea Santos')
            ->where('project.design.key', 'to_design')
            ->where('proposal.canEdit', true)
            ->where('proposal.nextVersion', 1)
            ->missing('requestDetails')
            ->missing('consultation')
            ->missing('ocularVisit'));
});

test('each brief part arrives only when its tab asks for it', function () {
    $this->request->files()->create(['file_name' => 'moodboard.pdf', 'file_path' => 'refs/moodboard.pdf']);

    $consultation = $this->project->schedules()->create([
        'schedule_type' => ProjectSchedule::TYPE_CONSULTATION,
        'start_datetime' => now()->subDays(10)->setTime(10, 0),
        'end_datetime' => now()->subDays(10)->setTime(11, 0),
        'schedule_status' => ProjectSchedule::STATUS_COMPLETED,
        'meeting_mode' => ProjectSchedule::MODE_FACE_TO_FACE,
    ]);
    AppointmentOutcome::create([
        'schedule_id' => $consultation->schedule_id,
        'notes' => "Fewer flowers, more warm lights.\n\nAdditional details: Family brings 5 centerpieces.",
        'recorded_by' => $this->pmUser->id,
        'recorded_at' => now()->subDays(10),
    ]);

    $this->actingAs($this->designerUser)->get(dppUrl($this))
        ->assertInertia(fn (Assert $page) => $page
            ->reloadOnly('consultation', fn (Assert $reload) => $reload
                ->where('consultation.summary', 'Fewer flowers, more warm lights.')
                ->where('consultation.additionalNotes', 'Family brings 5 centerpieces.')
                ->where('consultation.decision', 'Proceed')
                ->where('consultation.ocularVisitRequired', true)
                ->missing('requestDetails'))
            ->reloadOnly('requestDetails', fn (Assert $reload) => $reload
                ->where('requestDetails.request.venue', 'Garden Pavilion, Tagaytay')
                ->where('requestDetails.request.files.0.url', fn ($url) => str_starts_with($url, dppUrl($this, '/request-files/')))));
});

test('the ocular visit tab shows the site assessment, or that none was needed', function () {
    $visit = $this->project->schedules()->create([
        'schedule_type' => ProjectSchedule::TYPE_OCULAR_VISIT,
        'start_datetime' => now()->subDays(5)->setTime(10, 0),
        'end_datetime' => now()->subDays(5)->setTime(12, 0),
        'schedule_status' => ProjectSchedule::STATUS_COMPLETED,
    ]);
    $outcome = AppointmentOutcome::create(['schedule_id' => $visit->schedule_id, 'notes' => 'Hall is 24 x 18 m.', 'recorded_by' => $this->pmUser->id, 'recorded_at' => now()]);
    Storage::put('site/report.pdf', 'pdf');
    Storage::put('site/photo.jpg', 'jpg');
    $report = $outcome->files()->create(['file_type' => AppointmentOutcomeFile::TYPE_REPORT, 'file_name' => 'report.pdf', 'file_path' => 'site/report.pdf']);
    $outcome->files()->create(['file_type' => AppointmentOutcomeFile::TYPE_PHOTO, 'file_name' => 'photo.jpg', 'file_path' => 'site/photo.jpg']);

    $this->actingAs($this->designerUser)->get(dppUrl($this))
        ->assertInertia(fn (Assert $page) => $page->reloadOnly('ocularVisit', fn (Assert $reload) => $reload
            ->where('ocularVisit.required', true)
            ->where('ocularVisit.visit.findings', 'Hall is 24 x 18 m.')
            ->where('ocularVisit.visit.report.name', 'report.pdf')
            ->has('ocularVisit.visit.photos', 1)));

    $this->actingAs($this->designerUser)->get(dppUrl($this, "/site-assessment/files/{$report->outcome_file_id}"))->assertOk();

    $this->project->update(['ocular_visit_required' => false]);
    $this->actingAs($this->designerUser)->get(dppUrl($this))
        ->assertInertia(fn (Assert $page) => $page->reloadOnly('ocularVisit', fn (Assert $reload) => $reload
            ->where('ocularVisit.required', false)
            ->where('ocularVisit.visit', null)));
});

test('another Design Specialist cannot open the project or its files', function () {
    [$otherUser] = dppStaff(Role::DesignSpecialist, 'Design Specialist', 'Carlo');

    $this->actingAs($otherUser)->get(dppUrl($this))->assertNotFound();
    $this->actingAs($otherUser)->post(dppUrl($this, '/proposal'), dppComplete())->assertNotFound();
    expect(DesignProposal::count())->toBe(0);
});

/* ---------------- Save draft ---------------- */

test('a draft can be saved incomplete, stays hidden from the Project Manager and emails no one', function () {
    $this->actingAs($this->designerUser)->post(dppUrl($this, '/proposal'), [
        'action' => 'draft',
        'items' => [['name' => 'Stage backdrop', 'quantity' => 1, 'unit' => 'set', 'unitPrice' => '']],
    ])->assertSessionHasNoErrors();

    $draft = DesignProposal::sole();
    expect($draft->status)->toBe(DesignProposal::STATUS_DRAFT)
        ->and($draft->version_number)->toBe(1)
        ->and($draft->items()->sole()->unit)->toBe('set');
    Mail::assertNothingQueued();

    // Still the designer's turn; the PM sees nothing submitted.
    expect(\App\Http\Controllers\ProjectManager\DesignProposalController::latest($this->project->fresh()))->toBeNull();

    $this->actingAs($this->designerUser)->get(dppUrl($this))
        ->assertInertia(fn (Assert $page) => $page
            ->where('proposal.draft.items.0.name', 'Stage backdrop')
            ->where('project.design.key', 'to_design'));
});

test('saving again updates the same draft and a new 2D file replaces the old one', function () {
    $this->actingAs($this->designerUser)->post(dppUrl($this, '/proposal'), ['action' => 'draft', 'design2d' => UploadedFile::fake()->create('first.pdf', 100, 'application/pdf')]);
    $first = DesignProposalFile::sole();

    $this->actingAs($this->designerUser)->post(dppUrl($this, '/proposal'), ['action' => 'draft', 'design2d' => UploadedFile::fake()->create('second.png', 100, 'image/png')])
        ->assertSessionHasNoErrors();

    expect(DesignProposal::count())->toBe(1)
        ->and(DesignProposalFile::sole()->file_name)->toBe('second.png');
    Storage::assertMissing($first->file_path);
});

/* ---------------- Submit ---------------- */

test('submitting saves the version for the Project Manager and emails them', function () {
    $this->actingAs($this->designerUser)->post(dppUrl($this, '/proposal'), dppComplete([
        'externalLink' => 'https://drive.google.com/file/d/abc',
    ]))->assertSessionHasNoErrors();

    $proposal = DesignProposal::sole();
    expect($proposal->status)->toBe(DesignProposal::STATUS_SUBMITTED)
        ->and($proposal->version_number)->toBe(1)
        ->and((float) $proposal->quotation_amount)->toBe(115000.0)
        ->and($proposal->pm_review_decision)->toBe(DesignProposal::PENDING)
        ->and($proposal->external_link)->toBe('https://drive.google.com/file/d/abc')
        ->and($proposal->items()->count())->toBe(2)
        ->and($proposal->files()->sole()->file_category)->toBe(DesignProposalFile::CATEGORY_2D);
    Storage::assertExists($proposal->files()->sole()->file_path);

    Mail::assertQueued(CustomerActionMail::class, fn (CustomerActionMail $m) => $m->hasTo($this->pmUser->email)
        && str_starts_with($m->subjectLine, 'Design proposal submitted'));

    $this->actingAs($this->designerUser)->get(dppUrl($this))
        ->assertInertia(fn (Assert $page) => $page
            ->where('project.design.key', 'pm_review')
            ->where('proposal.canEdit', false)
            ->has('proposal.history', 1));
});

test('submitting needs the 2D design and a complete quotation', function () {
    $this->actingAs($this->designerUser)->post(dppUrl($this, '/proposal'), ['action' => 'submit'])
        ->assertSessionHasErrors(['design2d', 'items']);

    $this->actingAs($this->designerUser)->post(dppUrl($this, '/proposal'), dppComplete([
        'items' => [['name' => 'Stage backdrop', 'quantity' => 1, 'unitPrice' => '']],
    ]))->assertSessionHasErrors('items');

    expect(DesignProposal::where('status', DesignProposal::STATUS_SUBMITTED)->count())->toBe(0);
    Mail::assertNothingQueued();
});

test('files over 10 MB or of another type are rejected', function () {
    $this->actingAs($this->designerUser)->post(dppUrl($this, '/proposal'), dppComplete([
        'design2d' => UploadedFile::fake()->create('design.pdf', 11 * 1024, 'application/pdf'),
    ]))->assertSessionHasErrors('design2d');

    $this->actingAs($this->designerUser)->post(dppUrl($this, '/proposal'), dppComplete([
        'design2d' => UploadedFile::fake()->create('design.exe', 100),
    ]))->assertSessionHasErrors('design2d');

    $this->actingAs($this->designerUser)->post(dppUrl($this, '/proposal'), dppComplete([
        'design3d' => UploadedFile::fake()->create('model.skp', 11 * 1024),
    ]))->assertSessionHasErrors('design3d');

    expect(DesignProposal::count())->toBe(0);
});

test('a version cannot be submitted while the last one is still being reviewed', function () {
    dppSubmitted($this->project, $this->designer, 1);

    $this->actingAs($this->designerUser)->post(dppUrl($this, '/proposal'), dppComplete())
        ->assertSessionHasErrors('proposal');

    expect(DesignProposal::count())->toBe(1);
});

test('after a return for revision, the next version is prepared with the remarks shown', function () {
    $v1 = dppSubmitted($this->project, $this->designer, 1, [
        'pm_review_decision' => DesignProposal::APPROVED,
        'owner_review_decision' => DesignProposal::REVISION_REQUESTED,
        'owner_remarks' => 'Warmer lights, please.',
        'owner_reviewed_at' => now(),
    ]);
    $v1->items()->create(['item_name' => 'Flower arch', 'quantity' => 1, 'unit' => 'pc', 'unit_price' => 30000, 'subtotal' => 30000, 'sort_order' => 1]);

    $this->actingAs($this->designerUser)->get(dppUrl($this))
        ->assertInertia(fn (Assert $page) => $page
            ->where('proposal.nextVersion', 2)
            ->where('proposal.returned.by', 'the Owner')
            ->where('proposal.returned.remarks', 'Warmer lights, please.')
            ->missing('copyFrom')
            ->loadDeferredProps('proposal', fn (Assert $reload) => $reload
                ->where('copyFrom.label', 'Copy from version 1')
                ->where('copyFrom.items.0.unit', 'pc')));

    $this->actingAs($this->designerUser)->post(dppUrl($this, '/proposal'), dppComplete())->assertSessionHasNoErrors();

    expect(DesignProposal::where('version_number', 2)->sole()->status)->toBe(DesignProposal::STATUS_SUBMITTED);
});

test('the history is a light table; one version\'s details load only when its pop-up asks', function () {
    $v1 = dppSubmitted($this->project, $this->designer, 1, [
        'pm_review_decision' => DesignProposal::APPROVED,
        'pm_remarks' => 'Prices checked.',
        'pm_reviewed_at' => now(),
        'owner_review_decision' => DesignProposal::APPROVED,
        'owner_reviewed_at' => now(),
        'customer_decision' => DesignProposal::REVISION_REQUESTED,
        'customer_remarks' => 'Sage green backdrop, please.',
        'decision_date' => now(),
        'external_link' => 'https://drive.google.com/file/d/abc',
    ]);
    $v1->items()->create(['item_name' => 'Stage backdrop', 'quantity' => 1, 'unit' => 'set', 'unit_price' => 120000, 'subtotal' => 120000, 'sort_order' => 1]);
    Storage::put('design/v1.pdf', 'pdf');
    $v1->files()->create(['file_category' => DesignProposalFile::CATEGORY_2D, 'file_name' => 'design-v1.pdf', 'file_path' => 'design/v1.pdf', 'is_current' => true]);
    dppSubmitted($this->project, $this->designer, 2);

    $this->actingAs($this->designerUser)->get(dppUrl($this, '?version=1'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('proposal.history', 2)
            ->where('proposal.history.0.version', 2)
            ->where('proposal.history.1.state.label', 'Returned by the customer')
            ->missing('proposal.history.1.items')
            ->missing('versionDetail')
            ->reloadOnly('versionDetail', fn (Assert $reload) => $reload
                ->where('versionDetail.version', 1)
                ->where('versionDetail.submittedBy', 'Bianca Staff')
                ->where('versionDetail.reviews.0.role', 'Project Manager')
                ->where('versionDetail.reviews.0.name', 'Paolo Staff')
                ->where('versionDetail.reviews.2.role', 'Customer')
                ->where('versionDetail.reviews.2.name', 'Andrea Santos')
                ->where('versionDetail.reviews.2.remarks', 'Sage green backdrop, please.')
                ->where('versionDetail.files.0.viewable', true)
                ->where('versionDetail.externalLink', 'https://drive.google.com/file/d/abc')
                ->where('versionDetail.items.0.unit', 'set')
                ->where('versionDetail.finalizedByPm', true)));
});

test('the Design Specialist can open the files of their proposal', function () {
    $this->actingAs($this->designerUser)->post(dppUrl($this, '/proposal'), dppComplete())->assertSessionHasNoErrors();
    $file = DesignProposalFile::sole();

    $this->actingAs($this->designerUser)->get(dppUrl($this, "/proposal-files/{$file->proposal_file_id}"))->assertOk();
});

/* ---------------- Note to the Project Manager, and the PM's view of the history (Dec 4) ---------------- */

test('the note to the Project Manager is saved with the version and shown in its pop-up', function () {
    $this->actingAs($this->designerUser)->post(dppUrl($this, '/proposal'), ['action' => 'draft', 'designerNotes' => 'Lowered the arch.'])
        ->assertSessionHasNoErrors();
    $this->actingAs($this->designerUser)->get(dppUrl($this))
        ->assertInertia(fn (Assert $page) => $page->where('proposal.draft.notes', 'Lowered the arch.'));

    $this->actingAs($this->designerUser)->post(dppUrl($this, '/proposal'), dppComplete(['designerNotes' => 'Lowered the arch per the customer.']))
        ->assertSessionHasNoErrors();
    expect(DesignProposal::sole()->designer_notes)->toBe('Lowered the arch per the customer.');

    $this->actingAs($this->designerUser)->get(dppUrl($this, '?version=1'))
        ->assertInertia(fn (Assert $page) => $page->reloadOnly('versionDetail', fn (Assert $reload) => $reload
            ->where('versionDetail.notes', 'Lowered the arch per the customer.')));
});

test('a note over 1,000 characters is rejected', function () {
    $this->actingAs($this->designerUser)->post(dppUrl($this, '/proposal'), ['action' => 'draft', 'designerNotes' => str_repeat('a', 1001)])
        ->assertSessionHasErrors('designerNotes');
});

test('the Project Manager sees the note, every version, and a version\'s pop-up with their own file links', function () {
    dppSubmitted($this->project, $this->designer, 1, [
        'pm_review_decision' => DesignProposal::APPROVED,
        'owner_review_decision' => DesignProposal::REVISION_REQUESTED,
        'owner_remarks' => 'Warmer lights, please.',
        'owner_reviewed_at' => now(),
    ])->files()->create(['file_category' => DesignProposalFile::CATEGORY_2D, 'file_name' => 'v1.pdf', 'file_path' => 'design/v1.pdf', 'is_current' => true]);
    dppSubmitted($this->project, $this->designer, 2, ['designer_notes' => 'Warmer lights added.']);

    $pmUrl = "/project-manager/projects/{$this->project->project_id}";

    $this->actingAs($this->pmUser)->get($pmUrl.'?version=1')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('project.designProposal.version', 2)
            ->where('project.designProposal.notes', 'Warmer lights added.')
            ->has('project.designProposal.history', 2)
            ->where('project.designProposal.history.1.state.label', 'Returned by the Owner')
            ->missing('versionDetail')
            ->reloadOnly('versionDetail', fn (Assert $reload) => $reload
                ->where('versionDetail.reviews.1.role', 'Owner')
                ->where('versionDetail.reviews.1.remarks', 'Warmer lights, please.')
                ->where('versionDetail.files.0.url', fn ($url) => str_starts_with($url, $pmUrl.'/design-proposal/files/'))));
});
