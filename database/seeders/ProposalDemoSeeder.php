<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\AppointmentOutcome;
use App\Models\AppointmentOutcomeFile;
use App\Models\Billing;
use App\Models\Customer;
use App\Models\DesignProposal;
use App\Models\DesignProposalFile;
use App\Models\Employee;
use App\Models\EmployeePosition;
use App\Models\Project;
use App\Models\ProjectSchedule;
use App\Models\ProjectStatus;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\DesignDeadlines;
use App\Services\ReservationFees;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Demo projects for the Project Manager's Proposal step, added on top of the existing
 * data (nothing is deleted). Run it on its own:
 *
 *   php artisan db:seed --class=ProposalDemoSeeder
 *
 * All belong to customer@example.com and use dates relative to today:
 *   1. Ready to assign, ocular visit held with a report        (Wedding, in 60 days)
 *   2. Ready to assign, no ocular visit needed                 (Birthday, in 40 days)
 *   3. Assigned, preparing version 1, due in a few days        (Corporate, in 50 days)
 *   4. Assigned, version 1 overdue                             (Debut, in 45 days)
 *   5. Version 2 waiting for your review; the Owner returned 1 (Wedding, in 70 days)
 *   6. Version 1 with the Owner                                (Corporate, in 55 days)
 *   7. The customer returned version 1, tight schedule         (Birthday, in 12 days)
 *   8. The customer returned version 1, no deadline: event close (Debut, in 3 days)
 * Also adds a second Design Specialist (Marco Lim, designer2@example.com, password
 * "password") so the specialist cards have someone to compare with.
 *
 * Needs DatabaseSeeder first. Skips if the demo projects already exist.
 */
class ProposalDemoSeeder extends ProjectSeeder
{
    private const MARK = 'Proposal step demo';

    private const ASSESSMENT = __DIR__.'/samples/site-assessment';

    private const DESIGNS = __DIR__.'/samples/design-proposal';

    public function run(): void
    {
        if (ServiceRequest::query()->where('project_description', 'like', self::MARK.'%')->exists()) {
            $this->command?->info('The Proposal step demo projects are already there.');

            return;
        }

        $customerUser = User::query()->where('email', Role::Customer->value.'@example.com')->first();
        $customer = $customerUser ? Customer::query()->where('user_id', $customerUser->id)->first() : null;
        $projectManager = $this->employeeFor(Role::ProjectManager);
        $designSpecialist = $this->employeeFor(Role::DesignSpecialist);

        if ($customer === null || $projectManager === null || $designSpecialist === null) {
            $this->command?->warn('Run the DatabaseSeeder first: the customer, Project Manager and Design Specialist accounts are missing.');

            return;
        }

        $this->today = Carbon::today();
        $this->customer = $customer;
        $this->projectManager = $projectManager;
        $this->designSpecialist = $designSpecialist;

        DB::transaction(function () {
            $marco = $this->secondDesigner();

            // 1. Ready to assign: consultation done, fee paid, ocular visit held with a report.
            $p = $this->ready($this->demo('Wedding', 60, 150, 250000, 500000, 'Fernwood Gardens, Quezon City'), ocular: true);
            $this->heldVisit($p, -2);

            // 2. Ready to assign: no ocular visit needed.
            $this->ready($this->demo('Birthday', 40, 60, 50000, 100000, 'Function Room A, Ortigas'), ocular: false);

            // 3. Bianca is preparing version 1, due in a few days.
            $p = $this->designing($this->demo('Corporate', 50, 200, 100000, 250000, 'Shangri-La Ballroom, Makati'), $this->designSpecialist, assignedDaysAgo: 3);
            $this->deadline($p, DesignDeadlines::workingDaysFromToday(4));

            // 4. Marco is late with version 1.
            $p = $this->designing($this->demo('Debut', 45, 120, 100000, 250000, 'Rizal Park Hotel, Manila'), $marco, assignedDaysAgo: 12);
            $this->deadline($p, $this->today->copy()->subDays(2));

            // 5. Version 2 waits for the Project Manager; the Owner returned version 1.
            $p = $this->designing($this->demo('Wedding', 70, 180, 250000, 500000, 'Light of Love Events Place, Quezon City'), $this->designSpecialist, assignedDaysAgo: 14);
            $this->version($p, 1, 10, [
                'pm_review_decision' => DesignProposal::APPROVED, 'pm_reviewed_at' => $this->daysAgo(9),
                'owner_review_decision' => DesignProposal::REVISION_REQUESTED, 'owner_remarks' => 'Use the gold chiavari chairs and move the photo wall near the entrance.', 'owner_reviewed_at' => $this->daysAgo(8),
            ]);
            $this->version($p, 2, 1, [], render: true, extra: true);

            // 6. Version 1 is with the Owner.
            $p = $this->designing($this->demo('Corporate', 55, 80, 100000, 250000, 'Ayala Triangle Gardens, Makati'), $marco, assignedDaysAgo: 8);
            $this->version($p, 1, 2, ['pm_review_decision' => DesignProposal::APPROVED, 'pm_reviewed_at' => $this->daysAgo(1), 'pm_remarks' => 'Prices checked.']);

            // 7. The customer returned version 1 with the event 12 days away: tight schedule.
            $p = $this->designing($this->demo('Birthday', 12, 70, 50000, 100000, 'Clubhouse B, Alabang'), $this->designSpecialist, assignedDaysAgo: 9);
            $this->version($p, 1, 5, $this->customerReturned('Please make the balloon arch pastel instead of bright colors.'));
            DesignDeadlines::applyAutomatic($p);

            // 8. The customer returned version 1 with the event 3 days away: no room for a deadline.
            $p = $this->designing($this->demo('Debut', 3, 100, 100000, 250000, 'Pearl Hall, Pasay'), $marco, assignedDaysAgo: 10);
            $this->version($p, 1, 4, $this->customerReturned('Change the backdrop to champagne gold.'));
            $p->update(['design_deadline' => null]);
        });

        $this->command?->info('Added 8 Proposal step demo projects for customer@example.com.');
    }

    private function demo(string $type, int $inDays, int $guests, int $min, int $max, string $venue): ServiceRequest
    {
        $request = $this->standard($type, $inDays, '15:00', '22:00', $guests, $min, $max, $venue, requestedDaysAgo: 20);
        $request->update(['project_description' => self::MARK.": {$type} at {$venue}."]);

        return $request;
    }

    /** Consultation held, the customer said proceed, and the reservation fee is paid. */
    private function ready(ServiceRequest $request, bool $ocular): Project
    {
        $p = $this->project($request, $ocular ? ProjectStatus::SITE_ASSESSMENT : ProjectStatus::BOOKED, decision: Project::DECISION_PROCEED, ocular: $ocular);
        $this->schedule($p, ProjectSchedule::TYPE_CONSULTATION, -12, '10:00', '11:00', ProjectSchedule::STATUS_COMPLETED);
        $this->paidFee($p);

        return $p;
    }

    private function designing(ServiceRequest $request, Employee $designer, int $assignedDaysAgo): Project
    {
        $p = $this->project($request, ProjectStatus::DESIGNING, decision: Project::DECISION_PROCEED, ocular: false, assigned: -$assignedDaysAgo);
        $p->update(['design_specialist_id' => $designer->employee_id]);
        $this->schedule($p, ProjectSchedule::TYPE_CONSULTATION, -$assignedDaysAgo - 5, '10:00', '11:00', ProjectSchedule::STATUS_COMPLETED);
        $this->paidFee($p);

        return $p;
    }

    private function deadline(Project $p, Carbon $day): void
    {
        while (! DesignDeadlines::isOpen($day)) {
            $day->addDay();
        }
        $p->update(['design_deadline' => $day->toDateString()]);
    }

    private function paidFee(Project $p): void
    {
        app(ReservationFees::class)->issue($p, $this->today->copy()->subDays(10)->setTime(10, 0))
            ->update(['status' => Billing::STATUS_PAID]);
    }

    private function heldVisit(Project $p, int $inDays): void
    {
        $this->schedule($p, ProjectSchedule::TYPE_OCULAR_VISIT, $inDays, '09:00', '11:00', ProjectSchedule::STATUS_COMPLETED);
        $visit = $p->schedules()->where('schedule_type', ProjectSchedule::TYPE_OCULAR_VISIT)->latest('schedule_id')->first();
        $visit->update(['meeting_mode' => ProjectSchedule::MODE_FACE_TO_FACE, 'venue_ownership' => ProjectSchedule::VENUE_OWN_PROPERTY]);

        $outcome = AppointmentOutcome::create([
            'schedule_id' => $visit->schedule_id,
            'notes' => 'Main hall about 20 m x 14 m, 4 m ceiling. Loading bay at the back; power outlets on the east wall only.',
            'recorded_by' => $this->projectManager->user_id,
            'recorded_at' => $this->daysAgo(1),
        ]);

        $folder = sprintf('customers/%d/projects/%d/site-assessment', $this->customer->customer_id, $p->project_id);
        foreach (['site-assessment-report.pdf' => AppointmentOutcomeFile::TYPE_REPORT, 'venue-main-area.jpg' => AppointmentOutcomeFile::TYPE_PHOTO] as $name => $type) {
            Storage::put("{$folder}/{$name}", file_get_contents(self::ASSESSMENT.'/'.$name));
            $outcome->files()->create(['file_type' => $type, 'file_name' => $name, 'file_path' => "{$folder}/{$name}"]);
        }
    }

    /** @return array<string, mixed> approved by the Project Manager and the Owner, then returned by the customer */
    private function customerReturned(string $comments): array
    {
        return [
            'pm_review_decision' => DesignProposal::APPROVED, 'pm_reviewed_at' => $this->daysAgo(3),
            'owner_review_decision' => DesignProposal::APPROVED, 'owner_reviewed_at' => $this->daysAgo(2),
            'customer_decision' => DesignProposal::REVISION_REQUESTED, 'customer_remarks' => $comments, 'decision_date' => $this->daysAgo(1),
        ];
    }

    /** @param array<string, mixed> $reviews */
    private function version(Project $p, int $version, int $submittedDaysAgo, array $reviews, bool $render = false, bool $extra = false): void
    {
        $lines = [
            ['Stage backdrop', 'Custom-built backdrop with fabric draping', 1, 'set', 85000],
            ['Gold chiavari chairs', 'Rental, with cushions', 150, 'pc', 650],
            ['Floral centerpieces', 'Fresh flowers, per table', 15, 'pc', 2800],
            ['Lighting', 'Warm uplights and fairy lights', 1, 'lot', 18000],
        ];
        if ($extra) {
            $lines[] = ['Photo wall', 'Moved near the entrance', 1, 'set', 0]; // the price is for the Project Manager to fill in
        }

        $items = array_map(fn (array $l) => [
            'item_name' => $l[0], 'description' => $l[1], 'quantity' => $l[2], 'unit' => $l[3],
            'unit_price' => $l[4], 'subtotal' => $l[2] * $l[4],
        ], $lines);

        $proposal = DesignProposal::create([
            'project_id' => $p->project_id,
            'design_specialist_id' => $p->design_specialist_id,
            'version_number' => $version,
            'quotation_amount' => collect($items)->sum('subtotal'),
            'status' => DesignProposal::STATUS_SUBMITTED,
            'submitted_at' => $this->daysAgo($submittedDaysAgo),
            'designer_notes' => $version > 1 ? 'Chairs changed to gold chiavari; the photo wall is now near the entrance.' : 'First layout based on the consultation notes.',
        ] + $reviews);

        foreach ($items as $i => $item) {
            $proposal->items()->create($item + ['sort_order' => $i + 1]);
        }

        $folder = sprintf('customers/%d/projects/%d/design/v%d', $this->customer->customer_id, $p->project_id, $version);
        $files = ["design-proposal-v{$version}.pdf" => [DesignProposalFile::CATEGORY_2D, $version === 1 ? 'design-proposal-v1.pdf' : 'design-proposal-v2.pdf']];
        if ($render) {
            $files['3d-render-v2.jpg'] = [DesignProposalFile::CATEGORY_3D, '3d-render-v2.jpg'];
        }

        foreach ($files as $name => [$category, $sample]) {
            Storage::put("{$folder}/{$name}", file_get_contents(self::DESIGNS.'/'.$sample));
            $proposal->files()->create(['file_category' => $category, 'file_name' => $name, 'file_path' => "{$folder}/{$name}", 'is_current' => true]);
        }
    }

    /** Marco Lim, a second Design Specialist. */
    private function secondDesigner(): Employee
    {
        $user = User::query()->updateOrCreate(
            ['email' => 'designer2@example.com'],
            ['name' => 'Marco Lim', 'password' => 'password', 'email_verified_at' => now(), 'role' => Role::DesignSpecialist],
        );

        return Employee::query()->firstOrCreate(['user_id' => $user->id], [
            'position_id' => EmployeePosition::query()->where('position_name', 'Design Specialist')->value('position_id'),
            'first_name' => 'Marco',
            'last_name' => 'Lim',
            'contact_number' => '09185556666',
            'email' => $user->email,
            'employee_status' => Employee::STATUS_ACTIVE,
        ]);
    }

    private function daysAgo(int $days): Carbon
    {
        return $this->today->copy()->subDays($days)->setTime(10, 0);
    }
}
