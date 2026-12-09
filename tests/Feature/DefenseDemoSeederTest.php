<?php

use App\Enums\Role;
use App\Models\Billing;
use App\Models\Contract;
use App\Models\DesignProposal;
use App\Models\Employee;
use App\Models\EmployeePosition;
use App\Models\Project;
use App\Models\ProjectSchedule;
use App\Models\ProjectStatus;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\EventDates;
use Database\Seeders\DefenseBaseSeeder;
use Database\Seeders\DefenseDemoSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

/*
 * The defense demo data: the base (Technical Admin, website, catalog), then one custom
 * project per step of the customer's flow, using the staff the Technical Admin created.
 */

function ddStaff(Role $role, string $position, string $first): Employee
{
    $user = $role === Role::Customer ? null : User::factory()->create(['role' => $role, 'name' => "{$first} Staff"]);

    return Employee::create([
        'user_id' => $user?->id,
        'position_id' => EmployeePosition::where('position_name', $position)->value('position_id'),
        'first_name' => $first,
        'last_name' => 'Staff',
        'contact_number' => '0918'.random_int(1000000, 9999999),
        'email' => strtolower($first).'@gmail.com',
    ]);
}

beforeEach(function () {
    Storage::fake();
    Mail::fake();
    $this->travelTo(Carbon::parse('2026-12-11 07:00', 'Asia/Manila'));
    $this->seed(DefenseBaseSeeder::class);
});

test('the demo seeder waits for the staff the Technical Admin creates', function () {
    $this->seed(DefenseDemoSeeder::class);

    expect(ServiceRequest::query()->count())->toBe(0);
});

test('every step is where the demo needs it', function () {
    ddStaff(Role::ProjectManager, 'Project Manager', 'Paolo');
    ddStaff(Role::DesignSpecialist, 'Design Specialist', 'Bianca');
    ddStaff(Role::Customer, 'Fabrication Head', 'Mark');
    ddStaff(Role::Customer, 'Installation Head', 'Nathan');

    $this->seed(DefenseDemoSeeder::class);

    $project = fn (string $title) => Project::query()
        ->whereHas('serviceRequest', fn ($q) => $q->where('project_title', $title))
        ->with(['status', 'schedules', 'billings.payments', 'designProposals', 'contracts'])
        ->firstOrFail();
    $status = fn (string $title) => $project($title)->status->status_name;

    expect(ServiceRequest::query()->where('request_type', ServiceRequest::TYPE_CUSTOM)->count())->toBe(18)
        ->and(ServiceRequest::query()->where('request_status', ServiceRequest::STATUS_PENDING)->count())->toBe(1)
        ->and(ServiceRequest::query()->where('project_title', 'Christmas mall center display')->first()->files()->count())->toBe(2);

    // Consultation ended yesterday, link sent, not recorded.
    $consultation = $project("Valentine's atrium hearts")->schedules->firstWhere('schedule_type', ProjectSchedule::TYPE_CONSULTATION);
    expect($status("Valentine's atrium hearts"))->toBe(ProjectStatus::CONSULTATION)
        ->and($consultation->schedule_status)->toBe(ProjectSchedule::STATUS_CONFIRMED)
        ->and($consultation->end_datetime->isPast())->toBeTrue()
        ->and($consultation->meeting_link_sent_at)->not->toBeNull();

    // Reservation fee waiting for verification, with its receipt.
    $payment = $project('Summer launch pop-up booth')->billings->first()->payments->first();
    expect($payment->status)->toBe('submitted')->and(Storage::exists($payment->receipt_file_path))->toBeTrue();

    expect($status('Grand opening ribbon display'))->toBe(ProjectStatus::BOOKED)
        ->and($status('Lunar New Year lantern walk'))->toBe(ProjectStatus::SITE_ASSESSMENT)
        ->and($status('Anniversary sale facade'))->toBe(ProjectStatus::SITE_ASSESSMENT)
        ->and($status('Back-to-school activity area'))->toBe(ProjectStatus::DESIGNING);

    // Design proposals at each review.
    $latest = fn (string $title) => $project($title)->designProposals->sortByDesc('version_number')->first();
    expect($latest("Mother's Day flower wall")->pm_review_decision)->toBe(DesignProposal::PENDING)
        ->and($latest('Independence Day lobby display')->pm_review_decision)->toBe(DesignProposal::APPROVED)
        ->and($latest('Independence Day lobby display')->owner_review_decision)->toBe(DesignProposal::PENDING)
        ->and($latest('Independence Day lobby display')->items()->where('section', 'logistics')->count())->toBe(3)
        ->and($latest('Halloween trick-or-treat lane')->version_number)->toBe(2)
        ->and($latest('Halloween trick-or-treat lane')->customer_decision)->toBe(DesignProposal::PENDING);

    // Contracts.
    expect($project('Christmas village set-up')->contracts->first()->status)->toBe(Contract::STATUS_ISSUED)
        ->and($project('Fiesta street arch')->contracts->first()->status)->toBe(Contract::STATUS_SIGNED);

    // Execution.
    expect($status('Mall anniversary centerpiece'))->toBe(ProjectStatus::FABRICATING)
        ->and($status('Corporate lobby holiday tree'))->toBe(ProjectStatus::INSTALLING)
        ->and($project('Fabricated signage delivery')->isDeliveryOnly())->toBeTrue()
        ->and($status('Summer splash atrium'))->toBe(ProjectStatus::COMPLETED)
        ->and($project('Summer splash atrium')->billings->every(fn (Billing $b) => $b->status === Billing::STATUS_PAID))->toBeTrue()
        ->and($status('Pop-up kiosk styling'))->toBe(ProjectStatus::CANCELLED);

    $install = $project('Corporate lobby holiday tree')->schedules->firstWhere('schedule_type', ProjectSchedule::TYPE_INSTALLATION);
    expect($install->start_datetime->isToday())->toBeTrue()
        ->and($install->instructions_file_path)->not->toBeNull();

    // A date past the one-month lead time is fully booked by the three standard events,
    // so the live customer can see it blocked (an earlier date would be closed anyway).
    $full = EventDates::fullDays(Carbon::today()->addDays(14), Carbon::today()->addDays(60));
    expect($full)->toHaveCount(1)
        ->and($full[0])->toBeGreaterThanOrEqual(Carbon::today()->addMonthNoOverflow()->toDateString());

    // Their consultations take three slots inside the live customer's booking week.
    $taken = ProjectSchedule::where('schedule_type', ProjectSchedule::TYPE_CONSULTATION)
        ->whereHas('project.serviceRequest', fn ($q) => $q->where('request_type', 'standard'))
        ->get();
    expect($taken)->toHaveCount(3)
        ->and($taken->every(fn (ProjectSchedule $s) => $s->start_datetime->between(Carbon::today()->addDay(), Carbon::today()->addDays(7))))->toBeTrue();
});
