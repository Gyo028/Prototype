<?php

use App\Enums\Role;
use App\Mail\NoticeMail;
use App\Models\AppointmentOutcomeFile;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\EmployeePosition;
use App\Models\EventType;
use App\Models\Project;
use App\Models\ProjectSchedule;
use App\Models\ProjectStatus;
use App\Models\ServiceRequest;
use App\Models\SiteAccessDocument;
use App\Models\User;
use App\Services\OcularVisitScheduler;
use App\Support\DemoMode;
use Database\Seeders\ServiceAssetSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * The Project Manager's ocular visit step:
 *  - Recording the site assessment: the report (required), venue photos and notes; it
 *    opens at the visit's end time. A visit that did not happen is closed instead.
 *  - The site access documents of a rented venue: Confirm documents, or Request re-upload.
 *  - Moving the visit to another free slot.
 *  - The customer is emailed at each of these.
 */

beforeEach(function () {
    $this->withoutVite();
    $this->seed(ServiceAssetSeeder::class);
    Storage::fake();
    Mail::fake();

    $this->pm = User::factory()->create(['role' => Role::ProjectManager, 'name' => 'Paolo Reyes']);
    $manager = Employee::create([
        'user_id' => $this->pm->id,
        'position_id' => EmployeePosition::where('position_name', 'Project Manager')->value('position_id'),
        'first_name' => 'Paolo',
        'last_name' => 'Reyes',
        'contact_number' => '09181112222',
        'email' => 'pm@example.com',
    ]);

    $this->customerUser = User::factory()->create(['role' => Role::Customer, 'email' => 'andrea@example.com']);
    $customer = Customer::create([
        'user_id' => $this->customerUser->id,
        'first_name' => 'Andrea',
        'last_name' => 'Santos',
        'contact_number' => '09171234567',
    ]);

    $this->project = saProject($customer, $manager);
    // The ocular visit was yesterday, 9:00 to 11:00, at the customer's own property.
    $this->visit = $this->project->schedules()->create([
        'schedule_type' => ProjectSchedule::TYPE_OCULAR_VISIT,
        'start_datetime' => now()->subDay()->toDateString().' 09:00:00',
        'end_datetime' => now()->subDay()->toDateString().' 11:00:00',
        'schedule_status' => ProjectSchedule::STATUS_CONFIRMED,
        'meeting_mode' => ProjectSchedule::MODE_FACE_TO_FACE,
        'venue_ownership' => ProjectSchedule::VENUE_OWN_PROPERTY,
    ]);
});

/** A Wedding project whose reservation fee is paid and whose ocular visit is booked (status Site Assessment). */
function saProject(Customer $customer, Employee $manager): Project
{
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

    return Project::create([
        'service_request_id' => $request->service_request_id,
        'project_manager_id' => $manager->employee_id,
        'current_status_id' => ProjectStatus::idFor(ProjectStatus::SITE_ASSESSMENT),
        'customer_proceed_decision' => Project::DECISION_PROCEED,
        'ocular_visit_required' => true,
    ]);
}

function saSave($test, array $data)
{
    return $test->actingAs($test->pm)->post(route('project-manager.projects.site-assessment', $test->project), $data);
}

function saReport(string $name = 'site-report.pdf', string $mime = 'application/pdf'): UploadedFile
{
    return UploadedFile::fake()->create($name, 200, $mime);
}

function saPhoto(string $name): UploadedFile
{
    return UploadedFile::fake()->create($name, 100, 'image/jpeg');
}

function saPageProject($test): array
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

test('the project page shows the booked ocular visit and no assessment yet', function () {
    $project = saPageProject($this);

    expect($project['ocularVisitAt'])->toBe(now()->subDay()->toDateString().'T09:00')
        ->and($project['ocularVisitStatus'])->toBe('confirmed')
        ->and($project['siteAssessment'])->toBeNull()
        ->and($project['siteAccessDocuments'])->toBe([]);
});

test('saving the report and photos records the site assessment and marks the visit held', function () {
    saSave($this, [
        'findings' => 'Ceiling is 4.2 m. Free-standing structures only.',
        'report' => saReport(),
        'photos' => [saPhoto('stage.jpg'), saPhoto('entrance.jpg')],
    ])->assertSessionHasNoErrors();

    $visit = $this->visit->refresh()->load('outcome.files');
    expect($visit->schedule_status)->toBe(ProjectSchedule::STATUS_COMPLETED)
        ->and($visit->completed_at)->not->toBeNull()
        ->and($visit->outcome->notes)->toBe('Ceiling is 4.2 m. Free-standing structures only.')
        ->and($visit->outcome->recorded_by)->toBe($this->pm->id)
        ->and($visit->outcome->files)->toHaveCount(3);

    foreach ($visit->outcome->files as $file) {
        Storage::assertExists($file->file_path);
    }

    $saved = saPageProject($this)['siteAssessment'];
    expect($saved['assessedOn'])->toBe(now()->subDay()->toDateString())
        ->and($saved['report']['name'])->toBe('site-report.pdf')
        ->and($saved['report']['type'])->toBe('pdf')
        ->and($saved['photos'])->toHaveCount(2)
        ->and($saved['recordedBy'])->toBe('Paolo Reyes');
});

test('nothing is saved without a report', function () {
    saSave($this, ['findings' => 'Measured the hall.', 'photos' => [saPhoto('stage.jpg')]])
        ->assertSessionHasErrors('report');

    expect($this->visit->refresh()->schedule_status)->toBe(ProjectSchedule::STATUS_CONFIRMED)
        ->and($this->visit->outcome)->toBeNull();
});

test('the report must be a PDF or DOCX file', function () {
    saSave($this, ['report' => saPhoto('report.jpg')])->assertSessionHasErrors('report');

    expect($this->visit->refresh()->outcome)->toBeNull();
});

test('the assessment cannot be recorded before the visit', function () {
    $this->visit->update([
        'start_datetime' => now()->addDays(3)->toDateString().' 09:00:00',
        'end_datetime' => now()->addDays(3)->toDateString().' 11:00:00',
    ]);

    saSave($this, ['report' => saReport()])->assertSessionHasErrors('visit');

    expect($this->visit->refresh()->outcome)->toBeNull();
});

test('the assessment cannot be recorded while the visit is still going', function () {
    // Started an hour ago, ends in an hour.
    $this->visit->update([
        'start_datetime' => now('Asia/Manila')->subHour()->format('Y-m-d H:i:s'),
        'end_datetime' => now('Asia/Manila')->addHour()->format('Y-m-d H:i:s'),
    ]);

    saSave($this, ['report' => saReport()])->assertSessionHasErrors('visit');

    expect($this->visit->refresh()->outcome)->toBeNull();
});

test('with demo mode on, the assessment can be recorded before the visit', function () {
    DemoMode::set(true);
    $this->visit->update([
        'start_datetime' => now()->addDays(3)->toDateString().' 09:00:00',
        'end_datetime' => now()->addDays(3)->toDateString().' 11:00:00',
    ]);

    expect(saPageProject($this)['ocularBooking']['recordEarly'])->toBeTrue();

    saSave($this, ['report' => saReport()])->assertSessionHasNoErrors();

    expect($this->visit->refresh()->outcome)->not->toBeNull();
});

test('updating keeps the report, removes an unticked photo and adds a new one', function () {
    saSave($this, ['report' => saReport(), 'photos' => [saPhoto('stage.jpg'), saPhoto('entrance.jpg')]]);
    $photos = $this->visit->refresh()->outcome->files->where('file_type', AppointmentOutcomeFile::TYPE_PHOTO)->values();
    $removed = $photos[1];

    saSave($this, [
        'findings' => 'Added the ceiling photo.',
        'keepPhotoIds' => [$photos[0]->outcome_file_id],
        'photos' => [saPhoto('ceiling.jpg')],
    ])->assertSessionHasNoErrors();

    $files = $this->visit->refresh()->outcome->files;
    expect($files->where('file_type', AppointmentOutcomeFile::TYPE_REPORT))->toHaveCount(1)
        ->and($files->where('file_type', AppointmentOutcomeFile::TYPE_PHOTO)->pluck('file_name')->sort()->values()->all())->toBe(['ceiling.jpg', 'stage.jpg']);

    Storage::assertMissing($removed->file_path);
});

/** Puts the visit back to waiting for the Project Manager, with documents (both, or one) waiting to be checked. */
function saPending($test, bool $both = true)
{
    $test->visit->update(['schedule_status' => ProjectSchedule::STATUS_PENDING, 'venue_ownership' => null]);

    return collect(SiteAccessDocument::TYPES)->keys()->take($both ? 2 : 1)->map(fn (string $type) => SiteAccessDocument::create([
        'project_id' => $test->project->project_id,
        'document_type' => $type,
        'file_name' => "{$type}.pdf",
        'file_path' => "customers/1/projects/{$test->project->project_id}/site-access/{$type}.pdf",
        'status' => SiteAccessDocument::STATUS_SUBMITTED,
        'uploaded_by' => $test->customerUser->id,
        'uploaded_at' => now()->subDays(3),
    ]))->values();
}

function saPatch($test, string $route, array $data = [])
{
    return $test->actingAs($test->pm)->patch(route("project-manager.projects.{$route}", $test->project), $data);
}

function saMailed(string $subject): void
{
    Mail::assertSent(NoticeMail::class, fn (NoticeMail $m) => $m->hasTo('andrea@example.com') && str_starts_with($m->subjectLine, $subject));
}

test('the booked visit comes with its documents side by side and when it can be recorded', function () {
    saPending($this, both: false);

    $booking = saPageProject($this)['ocularBooking'];
    expect($booking['date'])->toBe(now()->subDay()->toDateString())
        ->and($booking['startTime'])->toBe('09:00')
        ->and($booking['status'])->toBe('pending')
        // Recording opens when the visit ends (9:00 to 11:00).
        ->and($booking['recordFrom'])->toStartWith(now()->subDay()->toDateString().'T11:00:00')
        ->and(collect($booking['documents'])->pluck('type')->all())->toBe(array_keys(SiteAccessDocument::TYPES))
        ->and($booking['documents'][0]['file']['status'])->toBe('submitted')
        ->and($booking['documents'][1]['file'])->toBeNull();
});

test('a visit still waiting for the Project Manager cannot be recorded as held', function () {
    saPending($this);

    saSave($this, ['report' => saReport()])->assertSessionHasErrors('visit');
    expect($this->visit->refresh()->outcome)->toBeNull();
});

test('a visit can be confirmed with one document or none: they are optional', function () {
    $docs = saPending($this, both: false);

    saPatch($this, 'ocular-visit.confirm')->assertSessionHasNoErrors();

    expect($docs[0]->refresh()->status)->toBe(SiteAccessDocument::STATUS_APPROVED)
        ->and($this->visit->refresh()->schedule_status)->toBe(ProjectSchedule::STATUS_CONFIRMED);
    saMailed('Your ocular visit is confirmed');
});

test('confirming the visit approves the documents sent, confirms it and emails the customer', function () {
    $docs = saPending($this);

    saPatch($this, 'ocular-visit.confirm')->assertSessionHasNoErrors();

    foreach ($docs as $doc) {
        expect($doc->refresh()->status)->toBe(SiteAccessDocument::STATUS_APPROVED)
            ->and($doc->reviewed_by)->toBe($this->pm->id);
    }
    expect($this->visit->refresh()->schedule_status)->toBe(ProjectSchedule::STATUS_CONFIRMED);
    saMailed('Your ocular visit is confirmed');
});

test('a document request needs a document picked and a reason', function () {
    saPending($this);

    saPatch($this, 'site-access-documents.request', ['types' => [], 'reason' => ''])->assertSessionHasErrors(['types', 'reason']);
    expect(SiteAccessDocument::where('status', SiteAccessDocument::STATUS_SUBMITTED)->count())->toBe(2);
});

test('requesting a new file sends back the picked one, approves the other and emails the reason', function () {
    [$letter, $permit] = saPending($this);

    saPatch($this, 'site-access-documents.request', [
        'types' => [SiteAccessDocument::TYPE_VENUE_PERMIT],
        'reason' => 'The permit is for a different date.',
    ])->assertSessionHasNoErrors();

    expect($permit->refresh()->status)->toBe(SiteAccessDocument::STATUS_REJECTED)
        ->and($permit->remarks)->toBe('The permit is for a different date.')
        ->and($letter->refresh()->status)->toBe(SiteAccessDocument::STATUS_APPROVED)
        ->and($this->visit->refresh()->schedule_status)->toBe(ProjectSchedule::STATUS_PENDING);
    saMailed('Please upload your site access documents');

    // While the new file is awaited, the visit can't be confirmed, and the same file can't be asked for twice.
    saPatch($this, 'ocular-visit.confirm')->assertSessionHasErrors('documents');
    saPatch($this, 'site-access-documents.request', ['types' => [SiteAccessDocument::TYPE_VENUE_PERMIT], 'reason' => 'Still waiting.'])
        ->assertSessionHasErrors('types');
});

test('a document the customer never sent can be requested; the visit waits until it arrives', function () {
    saPending($this, both: false); // only the authorization letter was sent

    saPatch($this, 'site-access-documents.request', [
        'types' => [SiteAccessDocument::TYPE_VENUE_PERMIT],
        'reason' => 'SMX needs a venue permit for outside contractors.',
    ])->assertSessionHasNoErrors();

    $request = SiteAccessDocument::query()->where('document_type', SiteAccessDocument::TYPE_VENUE_PERMIT)->sole();
    expect($request->status)->toBe(SiteAccessDocument::STATUS_REQUESTED)
        ->and($request->file_path)->toBeNull()
        ->and($request->remarks)->toBe('SMX needs a venue permit for outside contractors.')
        // The letter, not picked, counts as right.
        ->and(SiteAccessDocument::query()->where('document_type', SiteAccessDocument::TYPE_AUTHORIZATION_LETTER)->sole()->status)->toBe(SiteAccessDocument::STATUS_APPROVED);
    saMailed('Please upload your site access documents');

    $booking = saPageProject($this)['ocularBooking'];
    expect($booking['documents'][1]['requested'])->toBe('SMX needs a venue permit for outside contractors.')
        ->and($booking['documents'][1]['file'])->toBeNull();

    // Not confirmed until it arrives.
    saPatch($this, 'ocular-visit.confirm')->assertSessionHasErrors('documents');
    expect($this->visit->refresh()->schedule_status)->toBe(ProjectSchedule::STATUS_PENDING);

    // The customer's upload replaces the request, and the visit can be confirmed.
    app(App\Services\SiteAccessDocuments::class)->store(
        $this->project,
        SiteAccessDocument::TYPE_VENUE_PERMIT,
        Illuminate\Http\UploadedFile::fake()->create('permit.pdf', 100, 'application/pdf'),
        $this->customerUser,
    );
    expect($request->refresh()->replaced_at)->not->toBeNull();

    saPatch($this, 'ocular-visit.confirm')->assertSessionHasNoErrors();
    expect($this->visit->refresh()->schedule_status)->toBe(ProjectSchedule::STATUS_CONFIRMED);
});

test('the project manager can move the visit to a free slot; the old booking stays in the history', function () {
    $this->visit->update([
        'start_datetime' => now()->addDays(10)->toDateString().' 09:00:00',
        'end_datetime' => now()->addDays(10)->toDateString().' 11:00:00',
    ]);
    $slots = app(OcularVisitScheduler::class)->availableSlots($this->project);
    $date = array_key_first($slots);
    $time = $slots[$date][0];

    saPatch($this, 'ocular-visit.reschedule', ['date' => $date, 'time' => $time, 'reason' => 'The venue is closed that day.'])
        ->assertSessionHasNoErrors();

    expect($this->visit->refresh()->schedule_status)->toBe(ProjectSchedule::STATUS_CANCELLED)
        ->and($this->visit->remarks)->toBe('Rescheduled by the Project Manager: The venue is closed that day.');

    $new = app(OcularVisitScheduler::class)->current($this->project);
    expect($new->schedule_id)->not->toBe($this->visit->schedule_id)
        ->and($new->start_datetime->format('Y-m-d H:i'))->toBe("{$date} {$time}")
        ->and($new->schedule_status)->toBe(ProjectSchedule::STATUS_CONFIRMED)
        ->and($new->venue_ownership)->toBe(ProjectSchedule::VENUE_OWN_PROPERTY);
    saMailed('Your ocular visit was moved');

    $page = saPageProject($this);
    expect($page['ocularBooking']['date'])->toBe($date)
        ->and($page['ocularHistory'])->toHaveCount(1);
});

test('the new slot follows the same rules as the customer\'s booking', function () {
    // A past date and a missing reason are both refused; nothing changes.
    saPatch($this, 'ocular-visit.reschedule', ['date' => now()->subDays(2)->toDateString(), 'time' => '09:00', 'reason' => 'Moving it.'])
        ->assertSessionHasErrors('time');
    saPatch($this, 'ocular-visit.reschedule', ['date' => now()->addDays(10)->toDateString(), 'time' => '09:00', 'reason' => ''])
        ->assertSessionHasErrors('reason');

    expect($this->visit->refresh()->schedule_status)->toBe(ProjectSchedule::STATUS_CONFIRMED)
        ->and(ProjectSchedule::where('schedule_type', ProjectSchedule::TYPE_OCULAR_VISIT)->count())->toBe(1);
    Mail::assertNothingSent();
});

test('a visit that did not happen is closed with the reason and the customer is emailed', function () {
    saSave($this, ['held' => 'no', 'reason' => 'No access', 'note' => 'Security did not have us on the list.'])
        ->assertSessionHasNoErrors();

    expect($this->visit->refresh()->schedule_status)->toBe(ProjectSchedule::STATUS_CANCELLED)
        ->and($this->visit->remarks)->toBe('Venue did not allow access: Security did not have us on the list.')
        ->and($this->visit->outcome)->toBeNull();
    saMailed('Please book a new ocular visit');

    $page = saPageProject($this);
    expect($page['ocularBooking'])->toBeNull()
        ->and($page['siteAssessment'])->toBeNull()
        ->and($page['ocularHistory'])->toHaveCount(1);
});

test('a visit still waiting for the Project Manager can be closed as not held', function () {
    saPending($this);

    saSave($this, ['held' => 'no', 'reason' => 'Customer did not attend', 'note' => 'Nobody came to the venue.'])
        ->assertSessionHasNoErrors();

    expect($this->visit->refresh()->schedule_status)->toBe(ProjectSchedule::STATUS_CANCELLED);
});

test('a customer who did not attend the visit has the project cancelled, and the fee is kept', function () {
    saSave($this, ['held' => 'no', 'reason' => 'Customer did not attend', 'note' => 'Nobody came to the venue.'])
        ->assertSessionHasNoErrors();

    expect($this->visit->refresh()->schedule_status)->toBe(ProjectSchedule::STATUS_CANCELLED)
        ->and($this->project->fresh()->current_status_id)->toBe(App\Models\ProjectStatus::idFor(App\Models\ProjectStatus::CANCELLED));

    Mail::assertSent(App\Mail\CustomerNoticeMail::class, fn (App\Mail\CustomerNoticeMail $m) => $m->heading === 'Your project was cancelled'
        && str_contains($m->intro, 'not refundable'));
});

test('closing a visit as not held needs what happened and a note', function () {
    saSave($this, ['held' => 'no'])->assertSessionHasErrors(['reason', 'note']);
    saSave($this, ['held' => 'no', 'reason' => 'Something else', 'note' => 'x'])->assertSessionHasErrors('reason');

    expect($this->visit->refresh()->schedule_status)->toBe(ProjectSchedule::STATUS_CONFIRMED);
    Mail::assertNothingSent();
});

test('a visit not yet started cannot be closed as not held either', function () {
    $this->visit->update([
        'start_datetime' => now()->addDays(3)->toDateString().' 09:00:00',
        'end_datetime' => now()->addDays(3)->toDateString().' 11:00:00',
    ]);

    saSave($this, ['held' => 'no', 'reason' => 'Rescheduled', 'note' => 'Asked to move it.'])->assertSessionHasErrors('visit');
    expect($this->visit->refresh()->schedule_status)->toBe(ProjectSchedule::STATUS_CONFIRMED);
});

test('the customer is emailed once when the assessment is first recorded, not on updates', function () {
    saSave($this, ['report' => saReport()])->assertSessionHasNoErrors();
    saSave($this, ['findings' => 'Added a note.'])->assertSessionHasNoErrors();

    expect(Mail::sent(NoticeMail::class, fn (NoticeMail $m) => str_starts_with($m->subjectLine, 'Your ocular visit is done'))->count())->toBe(1);
});

test('the project manager can open a site assessment file; other roles cannot', function () {
    saSave($this, ['report' => saReport()]);
    $report = $this->visit->refresh()->outcome->files->first();

    $this->actingAs($this->pm)
        ->get(route('project-manager.projects.site-assessment.file', [$this->project, $report]))
        ->assertOk();

    $this->actingAs($this->customerUser)
        ->get(route('project-manager.projects.site-assessment.file', [$this->project, $report]))
        ->assertForbidden();
});