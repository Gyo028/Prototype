<?php

use App\Enums\Role;
use App\Models\Billing;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\DesignProposal;
use App\Models\Employee;
use App\Models\EmployeePosition;
use App\Models\EventType;
use App\Models\Payment;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\Contracts;
use App\Services\ReservationFees;
use Database\Seeders\ServiceAssetSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use App\Mail\CustomerActionMail;
use App\Mail\NoticeMail;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Project Manager > Projects > Contract: correct the event details before the customer
 * signs, then verify the signed contract or reject it with a reason.
 */

beforeEach(function () {
    $this->withoutVite();
    $this->seed(ServiceAssetSeeder::class);
    Storage::fake();

    $this->pm = User::factory()->create(['role' => Role::ProjectManager, 'name' => 'Paolo Reyes']);
    $manager = Employee::create([
        'user_id' => $this->pm->id,
        'position_id' => EmployeePosition::where('position_name', 'Project Manager')->value('position_id'),
        'first_name' => 'Paolo',
        'last_name' => 'Reyes',
        'contact_number' => '09181112222',
        'email' => 'pm@example.com',
    ]);

    $this->customerUser = User::factory()->create(['role' => Role::Customer]);
    $customer = Customer::create([
        'user_id' => $this->customerUser->id,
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

    // Contract step: reservation fee paid (₱25,000), design approved (₱200,000).
    $this->project = Project::create([
        'service_request_id' => $request->service_request_id,
        'project_manager_id' => $manager->employee_id,
        'current_status_id' => ProjectStatus::idFor(ProjectStatus::CONTRACT),
        'customer_proceed_decision' => Project::DECISION_PROCEED,
        'ocular_visit_required' => false,
    ]);
    app(ReservationFees::class)->issue($this->project)->update(['status' => Billing::STATUS_PAID]);

    $proposal = DesignProposal::create([
        'project_id' => $this->project->project_id,
        'version_number' => 1,
        'quotation_amount' => 200000,
        'status' => DesignProposal::STATUS_SUBMITTED,
        'submitted_at' => now()->subDays(5),
        'pm_review_decision' => DesignProposal::APPROVED,
        'owner_review_decision' => DesignProposal::APPROVED,
        'customer_decision' => DesignProposal::APPROVED,
        'decision_date' => now()->subDays(2),
    ]);
    $proposal->items()->create(['item_name' => 'Full styling', 'quantity' => 1, 'unit_price' => 200000, 'subtotal' => 200000, 'sort_order' => 1]);

    $this->contracts = app(Contracts::class);
    $this->contract = $this->contracts->issue($this->project, $proposal);
});
/** The customer uploads a signed copy. */
function pmCtSign($test): Contract
{
    $test->contracts->upload($test->contract, UploadedFile::fake()->create('signed-contract.pdf', 300, 'application/pdf'));

    return $test->contract->refresh();
}

function ctDecide($test, string $decision, array $data)
{
    return $test->actingAs($test->pm)->patch(route("project-manager.projects.contract.{$decision}", $test->project), $data);
}

function pmCtPage($test): array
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

test('the issued contract shows with the details printed on it, and no final bill yet', function () {
    $contract = pmCtPage($this)['contract'];

    expect($contract['code'])->toBe($this->contract->code())
        ->and($contract['version'])->toBe(1)
        ->and($contract['status'])->toBe('issued')
        ->and($contract['amount'])->toEqual(200000)
        ->and($contract['finalBill'])->toBeNull() // issued when the customer signs
        ->and($contract['canEdit'])->toBeTrue()
        ->and($contract['details'])->toBe(['venue' => 'Grand Palace Events Hall, Quezon City', 'guests' => 150, 'startTime' => '14:00', 'endTime' => '22:00'])
        ->and($contract['file']['url'])->toBe("/project-manager/projects/{$this->project->project_id}/contracts/{$this->contract->contract_id}/file?file=contract")
        ->and($contract['signedFile'])->toBeNull()
        ->and($contract['history'])->toBe([]);
});

test('the signed copy shows for review with the final bill, and the event details can no longer be edited', function () {
    pmCtSign($this);
    $contract = pmCtPage($this)['contract'];

    expect($contract['status'])->toBe('signed')
        ->and($contract['finalBill']['amount'])->toEqual(175000) // ₱200,000 − ₱25,000
        ->and($contract['canEdit'])->toBeFalse()
        ->and($contract['signedFile']['name'])->toBe('signed-contract.pdf')
        ->and($contract['signedFile']['extension'])->toBe('pdf')
        ->and($contract['signedFile']['url'])->toBe("/project-manager/projects/{$this->project->project_id}/contracts/{$this->contract->contract_id}/file")
        ->and($contract['signMethod'])->toBe('upload');
});

test('verifying the contract makes the fully signed copy and starts fabrication, with no new bill', function () {
    pmCtSign($this);

    ctDecide($this, 'approve', [])->assertSessionHasNoErrors();

    $this->contract->refresh();
    expect($this->contract->status)->toBe(Contract::STATUS_VERIFIED)
        ->and($this->contract->reviewed_by)->toBe($this->pm->id)
        ->and($this->contract->executed_contract_path)->not->toBeNull()
        ->and($this->project->billings()->where('billing_type', Billing::TYPE_FINAL_BILLING)->pluck('amount')->map(fn ($a) => (float) $a)->all())
        ->toBe([175000.0])
        ->and($this->project->refresh()->status->status_name)->toBe(ProjectStatus::FABRICATING);

    $page = pmCtPage($this)['contract'];
    expect($page['status'])->toBe('verified')
        ->and($page['reviewedBy'])->toBe('Paolo Reyes')
        ->and($page['executedFile']['url'])->toBe("/project-manager/projects/{$this->project->project_id}/contracts/{$this->contract->contract_id}/file?file=executed");
});

test('a contract cannot be rejected without a reason', function () {
    pmCtSign($this);

    ctDecide($this, 'reject', ['remarks' => '  '])->assertSessionHasErrors('remarks');

    expect($this->contract->refresh()->status)->toBe(Contract::STATUS_SIGNED);
});

test('rejecting saves the reason and issues the next version to sign', function () {
    pmCtSign($this);

    ctDecide($this, 'reject', ['remarks' => 'Page 2 is not signed.'])->assertSessionHasNoErrors();

    expect($this->contract->refresh()->status)->toBe(Contract::STATUS_REJECTED)
        ->and($this->contract->rejection_reason)->toBe('Page 2 is not signed.')
        ->and($this->project->contracts()->where('version_number', 2)->value('status'))->toBe(Contract::STATUS_ISSUED);

    $page = pmCtPage($this)['contract'];
    expect($page['version'])->toBe(2)
        ->and($page['status'])->toBe('issued')
        ->and($page['history'][0]['status'])->toBe('rejected')
        ->and($page['history'][0]['rejectionReason'])->toBe('Page 2 is not signed.');
});

test('an unsigned or already reviewed contract cannot be reviewed', function () {
    ctDecide($this, 'approve', [])->assertSessionHasErrors('remarks'); // not signed yet

    pmCtSign($this);
    ctDecide($this, 'approve', []);
    ctDecide($this, 'reject', ['remarks' => 'Too late.'])->assertSessionHasErrors('remarks');

    expect($this->contract->refresh()->status)->toBe(Contract::STATUS_VERIFIED);
});

test('verifying the final bill payment keeps the project in Fabricating', function () {
    pmCtSign($this);
    ctDecide($this, 'approve', []);

    // Fabrication already started when the contract was verified; paying the final bill doesn't move the status.
    $finalBill = $this->project->billings()->where('billing_type', Billing::TYPE_FINAL_BILLING)->sole();
    Storage::put('receipts/down.jpg', 'receipt');
    $payment = $finalBill->payments()->create([
        'amount_paid' => $finalBill->amount,
        'payment_reference' => '5566778899',
        'payment_date' => now(),
        'receipt_file_name' => 'down.jpg',
        'receipt_file_path' => 'receipts/down.jpg',
        'submitted_at' => now(),
        'payment_method' => Payment::METHOD_QR_PH,
        'status' => Payment::STATUS_SUBMITTED,
        'recorded_by' => $this->customerUser->id,
    ]);

    $this->actingAs($this->pm)
        ->patch(route('project-manager.projects.payments.verify', [$this->project, $payment]))
        ->assertSessionHasNoErrors();

    expect($this->project->refresh()->status->status_name)->toBe(ProjectStatus::FABRICATING);
});

test('paying the final bill before the contract is verified keeps the project in Contract', function () {
    pmCtSign($this);
    $finalBill = $this->project->billings()->where('billing_type', Billing::TYPE_FINAL_BILLING)->sole();
    Storage::put('receipts/early.jpg', 'receipt');
    $payment = $finalBill->payments()->create([
        'amount_paid' => $finalBill->amount,
        'payment_reference' => '1122334455',
        'payment_date' => now(),
        'receipt_file_name' => 'early.jpg',
        'receipt_file_path' => 'receipts/early.jpg',
        'submitted_at' => now(),
        'payment_method' => Payment::METHOD_QR_PH,
        'status' => Payment::STATUS_SUBMITTED,
        'recorded_by' => $this->customerUser->id,
    ]);

    $this->actingAs($this->pm)
        ->patch(route('project-manager.projects.payments.verify', [$this->project, $payment]))
        ->assertSessionHasNoErrors();

    expect($this->project->refresh()->status->status_name)->toBe(ProjectStatus::CONTRACT);
});

test('the project manager can open the contract files; other roles cannot', function () {
    pmCtSign($this);
    $url = route('project-manager.projects.contract.file', [$this->project, $this->contract]);

    $this->actingAs($this->pm)->get($url)->assertOk();
    $this->actingAs($this->pm)->get($url.'?file=contract&download=1')->assertDownload($this->contract->downloadName());
    $this->actingAs($this->customerUser)->get($url)->assertForbidden();
});

/* ---------- Corrections before signing ---------- */

/** This project's row on the Projects table. */
function plRowFor($test): array
{
    $rows = [];
    $test->actingAs($test->pm)->get(route('project-manager.projects'))
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$rows) {
            $all = $page->toArray();
            $rows = ($all['props'] ?? $all)['projects'];
        });

    return collect($rows)->firstWhere('id', $test->project->project_id);
}

function pmCtDetails($test, array $data)
{
    return $test->actingAs($test->pm)->patch(route('project-manager.projects.contract.details', $test->project), array_merge([
        'venue' => 'Grand Palace Events Hall, Quezon City',
        'guests' => 150,
        'startTime' => '14:00',
        'endTime' => '22:00',
    ], $data));
}

test('correcting the event details updates the project and issues a corrected version', function () {
    Mail::fake();
    $this->contract->update(['correction_note' => 'Wrong venue.', 'correction_requested_at' => now()]);

    pmCtDetails($this, ['venue' => 'Grand Ballroom, Marquis Events Place', 'guests' => 180, 'startTime' => '15:00'])->assertSessionHasNoErrors();

    $request = $this->project->serviceRequest->refresh();
    expect($request->venue)->toBe('Grand Ballroom, Marquis Events Place')
        ->and((int) $request->guest_count)->toBe(180)
        ->and(substr($request->event_start_time, 0, 5))->toBe('15:00');

    $v2 = $this->project->contracts()->where('version_number', 2)->sole();
    expect($this->contract->refresh()->status)->toBe(Contract::STATUS_REPLACED)
        ->and($this->contract->replaced_reason)->toBe('Event details corrected by the Project Manager.')
        ->and($v2->status)->toBe(Contract::STATUS_ISSUED)
        ->and($v2->contract_data['project']['venue'])->toBe('Grand Ballroom, Marquis Events Place')
        ->and($v2->contract_data['project']['guests'])->toBe(180)
        ->and($v2->correction_requested_at)->toBeNull()
        // No bill until the customer signs.
        ->and($this->project->billings()->where('billing_type', Billing::TYPE_FINAL_BILLING)->count())->toBe(0);
    Storage::assertExists($v2->contract_file_path);

    Mail::assertSent(NoticeMail::class, fn (NoticeMail $m) => $m->heading === 'Your corrected contract is ready' && $m->details['Venue'] === 'Grand Ballroom, Marquis Events Place');

    $page = pmCtPage($this)['contract'];
    expect($page['version'])->toBe(2)
        ->and($page['correction'])->toBeNull()
        ->and($page['history'][0]['status'])->toBe('replaced')
        ->and($page['history'][0]['correction']['note'])->toBe('Wrong venue.');
});

test('the event details need a change, valid values and an unsigned contract', function () {
    pmCtDetails($this, [])->assertSessionHasErrors(['venue' => 'Nothing was changed.']);
    pmCtDetails($this, ['venue' => ''])->assertSessionHasErrors('venue');
    pmCtDetails($this, ['guests' => 0])->assertSessionHasErrors('guests');
    pmCtDetails($this, ['endTime' => '16:00'])->assertSessionHasErrors('endTime'); // shorter than the minimum event length

    pmCtSign($this);
    pmCtDetails($this, ['venue' => 'Somewhere else'])->assertSessionHasErrors('venue');

    expect($this->project->contracts()->count())->toBe(1);
});

test('the customer reports a wrong detail; the Project Manager is emailed and asked to correct it', function () {
    Mail::fake();

    $this->actingAs($this->customerUser)
        ->post(route('customer.projects.contract.report', $this->project), ['note' => 'The venue should be the Grand Ballroom.'])
        ->assertSessionHasNoErrors();

    Mail::assertQueued(CustomerActionMail::class, fn (CustomerActionMail $m) => $m->hasTo('pm@example.com') && str_starts_with($m->subjectLine, 'Contract correction requested'));

    expect(pmCtPage($this)['contract']['correction']['note'])->toBe('The venue should be the Grand Ballroom.')
        ->and(plRowFor($this))->toMatchArray(['next' => 'Correct the contract details the customer reported', 'attention' => true]);
});

/* ---------- Emails ---------- */

test('the customer is emailed the reason when the contract is not accepted', function () {
    Mail::fake();
    pmCtSign($this);

    ctDecide($this, 'reject', ['remarks' => 'Page 2 is not signed.'])->assertSessionHasNoErrors();

    Mail::assertSent(NoticeMail::class, fn (NoticeMail $m) => $m->heading === 'Please sign your contract again' && $m->details['Reason'] === 'Page 2 is not signed.');
});
