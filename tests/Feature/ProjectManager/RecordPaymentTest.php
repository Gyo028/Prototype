<?php

use App\Enums\Role;
use App\Models\Billing;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\EmployeePosition;
use App\Models\EventType;
use App\Models\Payment;
use App\Models\Project;
use App\Models\ProjectSchedule;
use App\Models\ProjectStatus;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\ReservationFees;
use Database\Seeders\ServiceAssetSeeder;
use App\Mail\NoticeMail;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Recording cash and cheque payments on a bill's page.
 *   - The payment is always the bill's full amount, saved as verified with the method,
 *     the date and, for cheques, the cheque number and a photo of the cheque.
 *   - Nothing is saved when a required detail is missing.
 *   - A paid reservation fee books the project and confirms its event date.
 */

beforeEach(function () {
    $this->withoutVite();
    $this->seed(ServiceAssetSeeder::class);

    $this->pm = User::factory()->create(['role' => Role::ProjectManager, 'name' => 'Paolo Reyes']);
    $manager = Employee::create([
        'user_id' => $this->pm->id,
        'position_id' => EmployeePosition::where('position_name', 'Project Manager')->value('position_id'),
        'first_name' => 'Paolo',
        'last_name' => 'Reyes',
        'contact_number' => '09181112222',
        'email' => 'pm@example.com',
    ]);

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

    // After the consultation: the ₱25,000 reservation fee is due.
    $this->project = Project::create([
        'service_request_id' => $request->service_request_id,
        'project_manager_id' => $manager->employee_id,
        'current_status_id' => ProjectStatus::idFor(ProjectStatus::CONSULTATION),
        'customer_proceed_decision' => Project::DECISION_PROCEED,
        'ocular_visit_required' => true,
    ]);
    $this->project->schedules()->create([
        'schedule_type' => ProjectSchedule::TYPE_EVENT,
        'start_datetime' => $request->start_date->toDateString().' 14:00:00',
        'end_datetime' => $request->end_date->toDateString().' 22:00:00',
        'schedule_status' => ProjectSchedule::STATUS_TENTATIVE,
    ]);
    $this->fee = app(ReservationFees::class)->issue($this->project);
    Storage::fake();
});

/** A photo of a cheque, as the Project Manager would take it. */
function rpPhoto(string $name = 'cheque.jpg')
{
    return UploadedFile::fake()->create($name, 300, str_ends_with($name, '.pdf') ? 'application/pdf' : 'image/jpeg');
}

function rpRecord($test, array $data)
{
    return $test->actingAs($test->pm)->post(route('project-manager.projects.payments.record', $test->project), $data + [
        'billingId' => null,
        'paidOn' => now()->toDateString(),
    ]);
}
test('a cash payment is saved as verified for the full amount, books the project and confirms the event date', function () {
    rpRecord($this, ['method' => 'Cash'])->assertSessionHasNoErrors();

    $payment = $this->fee->payments()->first();
    expect($payment->payment_method)->toBe(Payment::METHOD_CASH)
        ->and((float) $payment->amount_paid)->toBe(25000.0)
        ->and($payment->status)->toBe(Payment::STATUS_VERIFIED)
        ->and($payment->verified_at)->not->toBeNull()
        ->and($payment->recorded_by)->toBe($this->pm->id)
        ->and($payment->receipt_file_path)->toBeNull()
        ->and($this->fee->refresh()->status)->toBe(Billing::STATUS_PAID)
        ->and($this->project->refresh()->status->status_name)->toBe(ProjectStatus::BOOKED)
        ->and($this->project->fresh('eventSchedule')->eventSchedule->schedule_status)->toBe(ProjectSchedule::STATUS_CONFIRMED);
});

test('an amount sent with the payment is ignored: it is always the full amount', function () {
    rpRecord($this, ['method' => 'Cash', 'amount' => 100])->assertSessionHasNoErrors();

    expect((float) $this->fee->payments()->value('amount_paid'))->toBe(25000.0)
        ->and($this->fee->refresh()->status)->toBe(Billing::STATUS_PAID);
});

test('a cheque payment keeps the cheque number and its photo, and shows who recorded it', function () {
    rpRecord($this, ['method' => 'Cheque', 'chequeNo' => 'BDO 004512', 'chequePhoto' => rpPhoto()])->assertSessionHasNoErrors();

    $payment = $this->fee->payments()->first();
    expect($payment->payment_reference)->toBe('BDO 004512')
        ->and($payment->receipt_file_name)->toBe('cheque.jpg');
    Storage::assertExists($payment->receipt_file_path);

    $this->actingAs($this->pm)
        ->get(route('project-manager.billing-payments.bill', $this->fee))
        ->assertInertia(fn (Assert $page) => $page
            ->where('history.0.method', 'Cheque')
            ->where('history.0.reference', 'BDO 004512')
            ->where('history.0.recordedBy', 'Paolo Reyes')
            ->where('history.0.receipt.name', 'cheque.jpg')
            ->where('bill.state', 'paid')
            ->where('record.canRecord', false));
});

test('nothing is saved when a required detail is missing', function () {
    rpRecord($this, ['method' => ''])->assertSessionHasErrors('method');
    rpRecord($this, ['method' => 'Cash', 'paidOn' => ''])->assertSessionHasErrors('paidOn');
    rpRecord($this, ['method' => 'Cheque', 'chequeNo' => '', 'chequePhoto' => rpPhoto()])->assertSessionHasErrors('chequeNo');
    rpRecord($this, ['method' => 'Cheque', 'chequeNo' => 'BDO 1'])->assertSessionHasErrors('chequePhoto');
    rpRecord($this, ['method' => 'Cheque', 'chequeNo' => 'BDO 1', 'chequePhoto' => UploadedFile::fake()->create('cheque.exe', 10)])->assertSessionHasErrors('chequePhoto');
    rpRecord($this, ['method' => 'Cash', 'paidOn' => now('Asia/Manila')->addDay()->toDateString()])->assertSessionHasErrors('paidOn');

    expect($this->fee->payments()->count())->toBe(0);
});

test('a paid bill, or one with a payment waiting for verification, cannot be recorded again', function () {
    $this->fee->payments()->create([
        'amount_paid' => 25000,
        'payment_reference' => '1029384756123',
        'payment_date' => now()->toDateString(),
        'submitted_at' => now(),
        'payment_method' => Payment::METHOD_QR_PH,
        'status' => Payment::STATUS_SUBMITTED,
    ]);
    rpRecord($this, ['method' => 'Cash'])->assertSessionHasErrors('target');

    $this->fee->payments()->delete();
    rpRecord($this, ['method' => 'Cash'])->assertSessionHasNoErrors();
    rpRecord($this, ['method' => 'Cash'])->assertSessionHasErrors('target'); // already paid

    expect($this->fee->payments()->count())->toBe(1);
});

test('a bill that is not this project\'s is refused', function () {
    rpRecord($this, ['billingId' => 999999, 'method' => 'Cash'])->assertSessionHasErrors('target');

    expect(Payment::count())->toBe(0);
});

test('recording a payment emails the customer a payment confirmation', function () {
    Mail::fake();

    rpRecord($this, ['method' => 'Cheque', 'chequeNo' => 'BDO-001234', 'chequePhoto' => rpPhoto('cheque.pdf')])->assertSessionHasNoErrors();

    Mail::assertSent(NoticeMail::class, fn (NoticeMail $m) => $m->heading === 'Payment confirmation'
        && $m->details['Payment method'] === 'Cheque no. BDO-001234'
        && $m->details['Remaining balance of this bill'] === '₱0.00');
});
