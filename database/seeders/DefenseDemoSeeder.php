<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Http\Controllers\Customer\ProjectController as CustomerProjectController;
use App\Http\Controllers\ProjectManager\ProjectController as PmProjectController;
use App\Models\AppointmentOutcome;
use App\Models\AppointmentOutcomeFile;
use App\Models\Billing;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\DesignProposal;
use App\Models\DesignProposalFile;
use App\Models\DesignProposalItem;
use App\Models\Employee;
use App\Models\Payment;
use App\Models\Project;
use App\Models\ProjectSchedule;
use App\Models\ProjectStatus;
use App\Models\ServiceRequest;
use App\Models\SiteAccessDocument;
use App\Models\User;
use App\Models\UserRole;
use App\Services\Contracts;
use App\Services\Holidays;
use App\Services\ReservationFees;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Step 2 of the defense demo: one custom project per step of the customer's flow, from
 * the request to the completed project, each with its data and files, plus the dates
 * that show as blocked when a standard event is requested live.
 *
 * Run after DefenseBaseSeeder and after the Technical Admin created the staff:
 *   php artisan db:seed --class=DefenseDemoSeeder
 *
 * It uses the staff already in the system (one active Project Manager, Design Specialist,
 * Fabrication Head and Installation Head; the Owner is optional), so their real emails get
 * the notices during the demo. Every seeded customer signs in with password "password".
 * Dates are relative to the day it runs: run it the day before or the morning of the
 * defense. It ends with a table of the dates to type in the live wedding demo.
 * Files come from database/seeders/samples/defense (all marked SAMPLE - FOR DEMO ONLY).
 */
class DefenseDemoSeeder extends ProjectSeeder
{
    private const SAMPLES = __DIR__.'/samples/defense';

    private const PASSWORD = 'password';

    /** The steps of a custom project, in order. A project is built up to its step. */
    private const STEPS = [
        'request', 'approved', 'consultation', 'consulted', 'fee_sent', 'booked', 'visit_booked', 'visit_held',
        'assessed', 'assigned', 'v1_pm', 'v1_owner', 'v2_customer', 'contract', 'signed', 'fabricating',
        'installing', 'completed',
    ];

    private const NOTES_SUMMARY = 'Client wants an eye-catching display that matches the season, with a photo spot for shoppers and lighted signage.';

    private const NOTES_ADDITIONAL = 'Mall rules: free-standing structures only, ingress after 10 PM, and all materials must be fire-retardant.';

    private const ASSESSMENT = 'Venue measured and checked. Main area is about 18 m x 12.5 m. Free-standing structures only (no nails or tape). '
        .'Ingress 10 PM to 6 AM; freight elevator limit 1,500 kg. Full details are in the report.';

    private Employee $fabricationHead;

    private Employee $installationHead;

    private ?User $pmUser = null;

    /** For the cheat sheet: [customer email, project code, step, what to show]. */
    private array $sheet = [];

    /** @var list<array{0: string, 1: string}> the live wedding demo's dates: [step, value] */
    private array $liveInputs = [];

    /** The day the seeded ocular visit takes (09:00 to 11:00). */
    private ?CarbonInterface $takenVisitDay = null;

    public function run(): void
    {
        if (Project::query()->exists() || ServiceRequest::query()->exists()) {
            $this->command?->error('There are already requests or projects. Run it on a fresh database: php artisan migrate:fresh --seed --seeder=DefenseBaseSeeder');

            return;
        }

        $pm = $this->staff(Role::ProjectManager);
        $designer = $this->staff(Role::DesignSpecialist);
        $fabrication = $this->head('Fabrication Head');
        $installation = $this->head('Installation Head');
        $missing = array_keys(array_filter([
            'Project Manager' => $pm === null,
            'Design Specialist' => $designer === null,
            'Fabrication Head' => $fabrication === null,
            'Installation Head' => $installation === null,
        ]));

        if ($missing !== []) {
            $this->command?->error('Missing in Technical Admin: '.implode(', ', $missing).'.');
            $this->command?->line('Project Manager and Design Specialist: a login in User Accounts with that role, then a record in Employee Records linked to that login, with the same position.');
            $this->command?->line('Fabrication Head and Installation Head: a record in Employee Records with that position and an email (no login needed).');
            $this->command?->line('Every employee record must be active.');

            return;
        }

        $this->today = Carbon::today();
        $this->projectManager = $pm;
        $this->designSpecialist = $designer;
        $this->fabricationHead = $fabrication;
        $this->installationHead = $installation;
        $this->pmUser = $pm->user;

        DB::transaction(function () {
            $this->seedCustomProjects();
            $this->seedBlockedDates();
        });

        $this->command?->table(['Customer login', 'Project', 'Step', 'What to show'], $this->sheet);
        $this->command?->info('Every customer\'s password: '.self::PASSWORD);
        $this->command?->newLine();
        $this->command?->info('Live wedding demo: the dates to type');
        $this->command?->table(['Step', 'Use this'], $this->liveInputs);
        if (! User::query()->where('role_id', UserRole::idFor(Role::Owner->value))->exists()) {
            $this->command?->warn('No Owner account yet: create one in Technical Admin to show the Owner review.');
        }
    }

    /* ------------------------------------------------------------------ */
    /*  The projects                                                       */
    /* ------------------------------------------------------------------ */

    private function seedCustomProjects(): void
    {
        // [first, last, title, venue, run from, run to (days from today), budget min, max, step, what to show]
        $plans = [
            ['Andrea', 'Santos', 'Christmas mall center display', 'Sample Mall Main Atrium, Pasig', 45, 80, 150000, 300000, 'request', 'PM: review and approve the request'],
            ['Miguel', 'Reyes', 'New Year countdown stage', 'Riverside Mall Activity Center, Makati', 50, 55, 200000, 400000, 'approved', 'Customer: book the consultation'],
            ['Carla', 'Mendoza', "Valentine's atrium hearts", 'Eastwood Mall Atrium, Quezon City', 60, 70, 100000, 250000, 'consultation', 'PM: record the consultation outcome'],
            ['Paolo', 'Garcia', 'Summer launch pop-up booth', 'Bay Mall Ground Floor, Pasay', 55, 75, 150000, 300000, 'fee_sent', 'PM: verify the reservation fee payment'],
            ['Bea', 'Villanueva', 'Grand opening ribbon display', 'North Point Mall Lobby, Quezon City', 50, 52, 120000, 200000, 'booked', 'Customer: book the ocular visit'],
            ['Joshua', 'Tan', 'Lunar New Year lantern walk', 'Chinatown Plaza Mall, Manila', 60, 75, 200000, 350000, 'visit_booked', 'PM: review the site access documents'],
            ['Kim', 'Navarro', 'Anniversary sale facade', 'Southgate Mall Facade, Alabang', 45, 60, 180000, 300000, 'visit_held', 'PM: record the site assessment'],
            ['Liza', 'Cruz', 'Back-to-school activity area', 'Metro Mall Event Hall, Mandaluyong', 55, 70, 150000, 300000, 'assigned', 'Design Specialist: submit the proposal'],
            ['Mark', 'Dela Rosa', "Mother's Day flower wall", 'Garden Mall Atrium, Taguig', 50, 60, 150000, 250000, 'v1_pm', 'PM: review and finalize the quotation'],
            ['Nina', 'Aquino', 'Independence Day lobby display', 'Heritage Mall Lobby, Manila', 45, 55, 150000, 300000, 'v1_owner', 'Owner: review the proposal'],
            ['Oscar', 'Lim', 'Halloween trick-or-treat lane', 'Westside Mall Corridor, Paranaque', 40, 50, 200000, 350000, 'v2_customer', 'Customer: review version 2'],
            ['Patricia', 'Gomez', 'Christmas village set-up', 'Central Mall Atrium, Ortigas', 35, 70, 250000, 450000, 'contract', 'Customer: sign the contract'],
            ['Rafael', 'Torres', 'Fiesta street arch', 'Town Center Plaza, Antipolo', 30, 32, 150000, 300000, 'signed', 'PM: verify the signed contract'],
            ['Sofia', 'Ramos', 'Mall anniversary centerpiece', 'Lakeside Mall Atrium, Santa Rosa', 20, 35, 200000, 350000, 'fabricating', 'PM: schedule the installation (choose the scope)'],
            ['Tomas', 'Bautista', 'Corporate lobby holiday tree', 'One Tower Lobby, Makati', 1, 30, 150000, 250000, 'installing', 'PM: mark the installation as done'],
            ['Vivian', 'Castro', 'Fabricated signage delivery', 'Harbor Mall Admin Office, Pasay', 2, 60, 100000, 150000, 'installing', 'PM: mark the delivery as done (delivery only)'],
            ['Walter', 'Ong', 'Summer splash atrium', 'Sunset Mall Atrium, Paranaque', -25, -5, 200000, 350000, 'completed', 'Completed: photos, paid bills, full history'],
        ];

        foreach ($plans as $i => [$first, $last, $title, $venue, $from, $to, $min, $max, $step, $show]) {
            $customer = $this->customerAccount($first, $last, $i);
            $this->customer = $customer;
            $scope = $title === 'Fabricated signage delivery' ? Project::SCOPE_DELIVERY : Project::SCOPE_SETUP_PULLOUT;
            $code = $this->build($customer, $title, $venue, $from, $to, $min, $max, $step, $scope);
            $this->sheet[] = [$customer->user->email, $code, $step, $show];
        }

        // A project the customer chose not to continue after the consultation.
        $customer = $this->customerAccount('Yna', 'Flores', count($plans));
        $this->customer = $customer;
        $request = $this->request($customer, 'Pop-up kiosk styling', 'Midtown Mall Kiosk Area, Pasig', 50, 60, 100000, 150000, -14);
        $project = $this->approve($request, -12);
        $consultation = $this->consultation($project, -6, true);
        $this->consultationOutcome($consultation, cancelled: true);
        $project->update(['customer_proceed_decision' => Project::DECISION_CANCELLED, 'current_status_id' => ProjectStatus::idFor(ProjectStatus::CANCELLED)]);
        $project->schedules()->where('schedule_type', ProjectSchedule::TYPE_EVENT)->update(['schedule_status' => ProjectSchedule::STATUS_CANCELLED]);
        $this->sheet[] = [$customer->user->email, $project->refresh()->project_code, 'cancelled', 'Cancelled after the consultation, with the reason'];
    }

    /**
     * Builds one custom project up to its step. Each earlier step happens a few days
     * before the next, ending today, so every date fits the rules.
     */
    private function build(Customer $customer, string $title, string $venue, int $from, int $to, int $min, int $max, string $step, string $scope): string
    {
        $target = array_search($step, self::STEPS, true);
        // The project's latest step was yesterday; a finished project's ended before its run started.
        $last = $step === 'completed' ? $from - 3 : -1;
        $at = fn (string $s) => $last - 2 * ($target - array_search($s, self::STEPS, true)); // days from today
        $reached = fn (string $s) => $target >= array_search($s, self::STEPS, true);
        $execution = in_array($step, ['installing', 'completed'], true);

        $request = $this->request($customer, $title, $venue, $from, $to, $min, $max, $at('request') - 3);
        if ($step === 'request') {
            return (string) $request->refresh()->request_code;
        }

        $project = $this->approve($request, $at('approved'));
        $project->update(['site_scope' => $scope]);
        if ($step === 'approved') {
            return $this->code($project);
        }

        if ($reached('consultation')) {
            // The consultation that is waiting to be recorded ended yesterday; the others are held.
            $consultation = $this->consultation($project, $step === 'consultation' ? -1 : $at('consultation'), $step !== 'consultation');
            if ($step === 'consultation') {
                return $this->code($project);
            }
            $this->consultationOutcome($consultation);
            $project->update(['customer_proceed_decision' => Project::DECISION_PROCEED, 'ocular_visit_required' => true]);
        }

        if ($reached('consulted')) {
            $fee = app(ReservationFees::class)->issue($project, $this->day($at('consulted'), '12:00'));
            $this->payment($fee, $at('fee_sent'), verified: $step !== 'fee_sent', receipt: 'receipt-reservation-fee.png');
            if ($step === 'fee_sent') {
                return $this->code($project);
            }
            $fee->update(['status' => Billing::STATUS_PAID]);
            $this->status($project, ProjectStatus::BOOKED);
            $project->schedules()->where('schedule_type', ProjectSchedule::TYPE_EVENT)->update(['schedule_status' => ProjectSchedule::STATUS_CONFIRMED]);
        }

        if ($step === 'booked') {
            return $this->code($project);
        }

        // The ocular visit: booked in 5 days and waiting for the documents, ended yesterday, or held.
        $visitDay = match ($step) {
            'visit_booked' => (int) $this->today->diffInDays($this->takenVisitDay = $this->openDay($this->today->copy()->addDays(4))),
            'visit_held' => -1,
            default => $at('visit_held'),
        };
        $visit = $this->ocularVisit($project, $visitDay, $step);
        $this->status($project, ProjectStatus::SITE_ASSESSMENT);
        if (in_array($step, ['visit_booked', 'visit_held'], true)) {
            return $this->code($project);
        }

        $this->siteAssessment($visit);
        if ($step === 'assessed') {
            return $this->code($project);
        }

        // The Design Specialist, with the deadline a week from the assignment.
        $assigned = $this->day($at('assigned'), '09:00');
        $project->update([
            'design_specialist_id' => $this->designSpecialist->employee_id,
            'design_assigned_at' => $assigned,
            'design_deadline' => $this->openDay($assigned->copy()->addDays(7))->toDateString(),
        ]);
        $this->status($project, ProjectStatus::DESIGNING);
        if ($step === 'assigned') {
            return $this->code($project);
        }

        $proposal = $this->proposalVersions($project, $step, $at);
        if (in_array($step, ['v1_pm', 'v1_owner', 'v2_customer'], true)) {
            return $this->code($project);
        }

        // The customer approved the design: the contract.
        $proposal->update(['customer_decision' => DesignProposal::APPROVED, 'decision_date' => $this->day($at('contract') - 1, '15:00')]);
        $this->status($project, ProjectStatus::CONTRACT);
        $contracts = app(Contracts::class);
        $contract = $contracts->issue($project->refresh(), $proposal, $this->day($at('contract') - 1, '16:00'));
        if ($step === 'contract') {
            return $this->code($project);
        }

        $contracts->signElectronically($contract, $this->signature(), $customer->full_name);
        if ($step === 'signed') {
            return $this->code($project);
        }

        $verifiedAt = $this->day($at('fabricating') - 1, '10:00');
        $contract->update([
            'status' => Contract::STATUS_VERIFIED,
            'signed_at' => $verifiedAt->copy()->subDay(),
            'reviewed_by' => $this->pmUser?->id,
            'reviewed_at' => $verifiedAt,
            'verified_at' => $verifiedAt,
        ]);
        $contracts->execute($contract->refresh(), $verifiedAt);
        $final = $contracts->issueFinalBill($project, $contract, $verifiedAt);
        $this->status($project, ProjectStatus::FABRICATING);

        // Fabrication: done before the set-up when the project is already installing.
        $runStart = $project->serviceRequest->start_date->copy();
        $fabricationDue = $execution ? $runStart->copy()->subDays(3) : $runStart->copy()->subDays(5);
        $fabrication = $this->workOrder($project, ProjectSchedule::TYPE_FABRICATION, $this->fabricationHead, $verifiedAt->copy()->startOfDay(), $fabricationDue->copy()->endOfDay(), 'fabrication-instructions.pdf', $verifiedAt);
        if ($step === 'fabricating') {
            return $this->code($project);
        }

        $this->complete($fabrication, ['fabrication-done-arch-frame.jpg', 'fabrication-done-panels.jpg'], 'All pieces are built and checked. Ready for the set-up.');

        // Installation (or delivery): today for a run that opens tomorrow; done for a finished run.
        $setUp = $step === 'completed' ? $runStart->copy()->subDay() : $this->today->copy()->addDays($scope === Project::SCOPE_DELIVERY ? 1 : 0);
        $installation = $this->workOrder($project, ProjectSchedule::TYPE_INSTALLATION, $this->installationHead, $setUp->copy()->startOfDay(), $setUp->copy()->endOfDay(), 'installation-instructions.pdf', $fabricationDue->copy()->setTime(15, 0));
        $this->status($project, ProjectStatus::INSTALLING);
        if ($step === 'installing') {
            return $this->code($project);
        }

        $this->complete($installation, ['installation-done-display.jpg'], 'Set-up is complete and checked with the mall administration.');
        $this->payment($final, (int) $this->today->diffInDays($setUp->copy()->subDay(), false), verified: true, receipt: 'receipt-final-bill.png');
        $final->update(['status' => Billing::STATUS_PAID]);
        $project->schedules()->where('schedule_type', ProjectSchedule::TYPE_EVENT)->update(['schedule_status' => ProjectSchedule::STATUS_COMPLETED]);
        $this->status($project, ProjectStatus::COMPLETED);

        return $this->code($project);
    }

    /* ------------------------------------------------------------------ */
    /*  The steps                                                          */
    /* ------------------------------------------------------------------ */

    /** The custom request, with the customer's two reference photos. */
    private function request(Customer $customer, string $title, string $venue, int $from, int $to, int $min, int $max, int $requestedDay): ServiceRequest
    {
        $request = ServiceRequest::create([
            'customer_id' => $customer->customer_id,
            'request_type' => ServiceRequest::TYPE_CUSTOM,
            'project_title' => $title,
            'request_date' => $this->today->copy()->addDays($requestedDay)->toDateString(),
            'start_date' => $this->today->copy()->addDays($from)->toDateString(),
            'end_date' => $this->today->copy()->addDays($to)->toDateString(),
            'venue' => $venue,
            'budget_min' => $min,
            'budget_max' => $max,
            'project_description' => "{$title} at {$venue}. We want a photo spot for shoppers and lighted signage, in the colors of the season.",
            'request_status' => ServiceRequest::STATUS_PENDING,
        ]);

        foreach (['reference-photo-mall-display.jpg', 'reference-color-mood.jpg'] as $sample) {
            $request->files()->create([
                'file_name' => $sample,
                'file_path' => $this->put("customers/{$customer->customer_id}/requests/{$request->service_request_id}/{$sample}", $sample),
            ]);
        }

        return $request;
    }

    /** The Project Manager approved the request: the project, its run and the PM. */
    private function approve(ServiceRequest $request, int $day): Project
    {
        $request->update(['request_status' => ServiceRequest::STATUS_APPROVED, 'reviewed_at' => $this->day($day, '10:00')]);

        return $this->project($request->refresh(), ProjectStatus::CONSULTATION, eventStatus: ProjectSchedule::STATUS_TENTATIVE);
    }

    /** An online consultation with its meeting link sent; held, or ended and waiting to be recorded. */
    private function consultation(Project $project, int $day, bool $held): ProjectSchedule
    {
        return $project->schedules()->create([
            'schedule_type' => ProjectSchedule::TYPE_CONSULTATION,
            'start_datetime' => $this->day($day, '10:00'),
            'end_datetime' => $this->day($day, '11:00'),
            'schedule_status' => $held ? ProjectSchedule::STATUS_COMPLETED : ProjectSchedule::STATUS_CONFIRMED,
            'meeting_mode' => ProjectSchedule::MODE_ONLINE,
            'meeting_link' => 'https://meet.google.com/demo-'.strtolower(substr(md5((string) $project->project_id), 0, 3)).'-'.substr(md5('x'.$project->project_id), 0, 4),
            'meeting_link_sent_at' => $this->day($day - 2, '15:00'),
        ]);
    }

    private function consultationOutcome(ProjectSchedule $consultation, bool $cancelled = false): void
    {
        $notes = self::NOTES_SUMMARY.PmProjectController::NOTE_ADDITIONAL.self::NOTES_ADDITIONAL;
        if ($cancelled) {
            $notes .= PmProjectController::NOTE_REASON.'The client moved the budget to a mall-wide sale event this season.';
        }

        $outcome = AppointmentOutcome::create([
            'schedule_id' => $consultation->schedule_id,
            'notes' => $notes,
            'recorded_by' => $this->pmUser?->id,
            'recorded_at' => $consultation->end_datetime->copy()->addHour(),
        ]);

        $this->attach($outcome, $this->folder($consultation->project, 'consultation'), 'consultation-notes.docx', AppointmentOutcomeFile::TYPE_ATTACHMENT);
    }

    /** A payment with its receipt: waiting for the Project Manager, or verified. */
    private function payment(Billing $bill, int $day, bool $verified, string $receipt): void
    {
        $customer = $bill->project->serviceRequest->customer;
        $paidAt = $this->day($day, '09:15');

        $bill->payments()->create([
            'amount_paid' => $bill->amount,
            'payment_reference' => 'DEMO'.str_pad((string) $bill->billing_id, 9, '0', STR_PAD_LEFT),
            'payment_date' => $paidAt,
            'receipt_file_name' => $receipt,
            'receipt_file_path' => $this->put(sprintf('customers/%d/billings/%d/receipts/%s', $customer->customer_id, $bill->billing_id, $receipt), $receipt),
            'submitted_at' => $paidAt->copy()->addMinutes(10),
            'payment_method' => Payment::METHOD_QR_PH,
            'status' => $verified ? Payment::STATUS_VERIFIED : Payment::STATUS_SUBMITTED,
            'recorded_by' => $customer->user_id,
            'verified_at' => $verified ? $paidAt->copy()->addDay()->setTime(10, 0) : null,
        ]);
    }

    /**
     * The ocular visit at a third-party venue, with the authorization letter and the venue
     * permit: waiting for review (booked), approved and ended yesterday, or held.
     */
    private function ocularVisit(Project $project, int $day, string $step): ProjectSchedule
    {
        $booked = $step === 'visit_booked';
        $visit = $project->schedules()->create([
            'schedule_type' => ProjectSchedule::TYPE_OCULAR_VISIT,
            'start_datetime' => $this->day($day, '09:00'),
            'end_datetime' => $this->day($day, '11:00'),
            'schedule_status' => match ($step) {
                'visit_booked' => ProjectSchedule::STATUS_PENDING,
                'visit_held' => ProjectSchedule::STATUS_CONFIRMED,
                default => ProjectSchedule::STATUS_COMPLETED,
            },
            'venue_ownership' => ProjectSchedule::VENUE_THIRD_PARTY,
        ]);

        $uploadedAt = $this->day(min($day, 0) - 3, '09:00');
        $customerUserId = $project->serviceRequest->customer->user_id;
        foreach ([SiteAccessDocument::TYPE_AUTHORIZATION_LETTER => 'authorization-letter.pdf', SiteAccessDocument::TYPE_VENUE_PERMIT => 'venue-permit.pdf'] as $type => $sample) {
            SiteAccessDocument::create([
                'project_id' => $project->project_id,
                'document_type' => $type,
                'file_name' => $sample,
                'file_path' => $this->put($this->folder($project, 'site-access')."/{$sample}", $sample),
                'status' => $booked ? SiteAccessDocument::STATUS_SUBMITTED : SiteAccessDocument::STATUS_APPROVED,
                'uploaded_by' => $customerUserId,
                'uploaded_at' => $uploadedAt,
                'reviewed_by' => $booked ? null : $this->pmUser?->id,
                'reviewed_at' => $booked ? null : $uploadedAt->copy()->addDay(),
            ]);
        }

        return $visit;
    }

    /** The site assessment: findings, the report and three venue photos. */
    private function siteAssessment(ProjectSchedule $visit): void
    {
        $outcome = AppointmentOutcome::create([
            'schedule_id' => $visit->schedule_id,
            'notes' => self::ASSESSMENT,
            'recorded_by' => $this->pmUser?->id,
            'recorded_at' => $visit->end_datetime->copy()->addHours(3),
        ]);

        $folder = $this->folder($visit->project, 'site-assessment');
        $this->attach($outcome, $folder, 'site-assessment-report.pdf', AppointmentOutcomeFile::TYPE_REPORT);
        foreach (['venue-main-area.jpg', 'venue-entrance.jpg', 'venue-stage-wall.jpg'] as $photo) {
            $this->attach($outcome, $folder, $photo, AppointmentOutcomeFile::TYPE_PHOTO);
        }
    }

    /**
     * The design proposal versions for the step:
     *  - v1_pm: version 1 waiting for the Project Manager;
     *  - v1_owner: version 1 finalized by the PM (with logistics lines), waiting for the Owner;
     *  - v2_customer and later: version 1 sent back by the customer, version 2 approved by the
     *    PM and the Owner and waiting for the customer (the later steps approve it).
     */
    private function proposalVersions(Project $project, string $step, callable $at): DesignProposal
    {
        $submitted = $this->day($at('v1_pm'), '16:00');
        $v1 = $this->proposal($project, 1, $submitted, render: true);

        if ($step === 'v1_pm') {
            return $v1;
        }

        $this->finalize($v1, $submitted->copy()->addHours(20));
        if ($step === 'v1_owner') {
            return $v1;
        }

        $v1->update([
            'owner_review_decision' => DesignProposal::APPROVED,
            'owner_reviewed_at' => $submitted->copy()->addDay(),
            'customer_decision' => DesignProposal::REVISION_REQUESTED,
            'customer_remarks' => 'Please make the arch wider for group photos and use warm white lights only.',
            'decision_date' => $submitted->copy()->addDays(2),
        ]);

        $v2At = $this->day($at('v2_customer') - 1, '11:00');
        $v2 = $this->proposal($project, 2, $v2At, render: true, extra: [['Wider arch extension', 1, 'set', 25000]]);
        $this->finalize($v2, $v2At->copy()->addHours(3));
        $v2->update(['owner_review_decision' => DesignProposal::APPROVED, 'owner_reviewed_at' => $v2At->copy()->addHours(6)]);

        return $v2->refresh();
    }

    /** One version from the Design Specialist: the design and decor lines, the 2D file and the 3D render. */
    private function proposal(Project $project, int $version, CarbonInterface $submittedAt, bool $render, array $extra = []): DesignProposal
    {
        $lines = collect([
            ['Center display structure', 1, 'set', 120000],
            ['Lighted signage', 2, 'pc', 18000],
            ['Foam flower and ornament installation', 1, 'lot', 45000],
            ['Gift box sets', 4, 'set', 3500],
            ...$extra,
        ]);

        $proposal = DesignProposal::create([
            'project_id' => $project->project_id,
            'design_specialist_id' => $project->design_specialist_id,
            'version_number' => $version,
            'quotation_amount' => $lines->sum(fn ($l) => $l[1] * $l[3]),
            'status' => DesignProposal::STATUS_SUBMITTED,
            'submitted_at' => $submittedAt,
            'designer_notes' => $version === 1 ? 'Arch and tree follow the mall rules: free-standing, fire-retardant foam.' : 'Wider arch as the client asked; warm white lights only.',
        ]);

        foreach ($lines->values() as $i => [$name, $qty, $unit, $price]) {
            $proposal->items()->create([
                'section' => DesignProposalItem::SECTION_DECOR,
                'item_name' => $name,
                'description' => null,
                'quantity' => $qty,
                'unit' => $unit,
                'unit_price' => $price,
                'subtotal' => $qty * $price,
                'sort_order' => $i + 1,
            ]);
        }

        $folder = $this->folder($project, "design/v{$version}");
        $this->proposalFile($proposal, $folder, '2d-layout-design.pdf', DesignProposalFile::CATEGORY_2D);
        if ($render) {
            $this->proposalFile($proposal, $folder, '3d-render.jpg', DesignProposalFile::CATEGORY_3D);
        }
        $proposal->forceFill(['created_at' => $submittedAt, 'updated_at' => $submittedAt])->saveQuietly();

        return $proposal;
    }

    /** The Project Manager finalized the quotation: the logistics and venue lines, then approved. */
    private function finalize(DesignProposal $proposal, CarbonInterface $at): void
    {
        $order = (int) $proposal->items()->max('sort_order');
        foreach ([['Mall ingress/egress fee', 1, 'lot', 8000], ['Night set-up and teardown crew', 8, 'pax', 1200], ['Trucking', 2, 'trip', 4500]] as $i => [$name, $qty, $unit, $price]) {
            $proposal->items()->create([
                'section' => DesignProposalItem::SECTION_LOGISTICS,
                'item_name' => $name,
                'description' => null,
                'quantity' => $qty,
                'unit' => $unit,
                'unit_price' => $price,
                'subtotal' => $qty * $price,
                'sort_order' => $order + $i + 1,
            ]);
        }

        $proposal->update([
            'quotation_amount' => (float) $proposal->items()->sum('subtotal'),
            'pm_review_decision' => DesignProposal::APPROVED,
            'pm_reviewed_at' => $at,
        ]);
    }

    /** A fabrication or installation with its Head, the instructions and the work order sent. */
    private function workOrder(Project $project, string $type, Employee $head, CarbonInterface $start, CarbonInterface $end, string $instructions, CarbonInterface $sentAt): ProjectSchedule
    {
        $schedule = $project->schedules()->create([
            'schedule_type' => $type,
            'start_datetime' => $start,
            'end_datetime' => $end,
            'schedule_status' => ProjectSchedule::STATUS_CONFIRMED,
            'assigned_employee_id' => $head->employee_id,
            'activity' => mb_substr(CustomerProjectController::titleOf($project->serviceRequest), 0, 255),
            'changed_by' => $this->pmUser?->id,
            'instructions_file_name' => $instructions,
            'instructions_file_path' => $this->put($this->folder($project, "{$type}/work-order")."/{$instructions}", $instructions),
            'work_order_sent_at' => $sentAt,
        ]);
        $project->unsetRelation('schedules');

        return $schedule;
    }

    /** Marks the work done, with photos of the finished work. */
    private function complete(ProjectSchedule $schedule, array $photos, string $note): void
    {
        $doneAt = $schedule->end_datetime->copy()->setTime(17, 30);
        $schedule->update(['schedule_status' => ProjectSchedule::STATUS_COMPLETED, 'completed_at' => $doneAt]);

        $outcome = AppointmentOutcome::create([
            'schedule_id' => $schedule->schedule_id,
            'notes' => $note,
            'recorded_by' => $this->pmUser?->id,
            'recorded_at' => $doneAt,
        ]);

        $folder = $this->folder($schedule->project, "{$schedule->schedule_type}/completion");
        foreach ($photos as $photo) {
            $this->attach($outcome, $folder, $photo, AppointmentOutcomeFile::TYPE_PHOTO);
        }
    }

    /* ------------------------------------------------------------------ */
    /*  Blocked dates for the live standard request                        */
    /* ------------------------------------------------------------------ */

    /**
     * Three standard events on one date just past the one-month lead time, so that date
     * shows as fully booked in the live service request. Their consultations take the
     * 9, 10 and 11 AM slots three days out, inside the live customer's booking week.
     * Then the dates to type in the live wedding demo, all checked against the same rules
     * the forms use, with a few days to spare in case the demo runs a day or two later.
     */
    private function seedBlockedDates(): void
    {
        $customer = $this->customerAccount('Grace', 'Lopez', 40);
        $this->customer = $customer;
        $full = $this->openDay($this->today->copy()->addMonthNoOverflow()->addDays(5));
        $consultDay = $this->openDay($this->today->copy()->addDays(3));
        $days = (int) $this->today->diffInDays($full);

        foreach ([['Wedding', '15:00', '22:00', 150], ['Birthday', '10:00', '14:00', 80], ['Corporate', '17:00', '21:00', 200]] as $i => [$type, $from, $to, $guests]) {
            $request = $this->standard($type, $days, $from, $to, $guests, 100000, 250000, 'Sample Events Place, Pasig', requestedDaysAgo: 5);
            $project = $this->project($request, ProjectStatus::CONSULTATION, eventStatus: ProjectSchedule::STATUS_TENTATIVE);
            $project->schedules()->create([
                'schedule_type' => ProjectSchedule::TYPE_CONSULTATION,
                'start_datetime' => $consultDay->copy()->setTime(9 + $i, 0),
                'end_datetime' => $consultDay->copy()->setTime(10 + $i, 0),
                'schedule_status' => ProjectSchedule::STATUS_CONFIRMED,
                'meeting_mode' => ProjectSchedule::MODE_FACE_TO_FACE,
            ]);
        }

        $this->sheet[] = [$customer->user->email, '3 standard events', 'blocked dates', 'Full on '.$full->format('M j').'; consultation slots taken on '.$consultDay->format('M j')];

        $wedding = $this->openDay($full->copy()->addDays(3));
        $format = fn (CarbonInterface $day) => $day->format('D, M j, Y');

        $this->liveInputs = [
            ['Part 1 · Fully booked date (show, do not pick)', $format($full)],
            ['Part 1 · Wedding date to pick', $format($wedding).', 3:00 PM to 10:00 PM'],
            ['Part 2 · Consultation: taken slots (show)', $format($consultDay).', 9:00, 10:00 and 11:00 AM'],
            ['Part 2 · Consultation to book', $format($consultDay).', 2:00 PM, Online'],
            ['Part 2 · Ocular visit: taken (show)', $this->takenVisitDay ? $format($this->takenVisitDay).', 9:00 and 11:00 AM' : '-'],
            ['Part 2 · Ocular visit to book', $this->takenVisitDay ? $format($this->takenVisitDay).', 1:00 PM' : '-'],
            ['Part 3 · Design deadline', $format($this->openDay($this->today->copy()->addDays(6)))],
            ['Part 5 · Fabrication due', $format($this->openDay($wedding->copy()->subDays(5)))],
            ['Part 5 · Installation set-up day', $format($wedding).' (egress the same night)'],
        ];
    }

    /* ------------------------------------------------------------------ */
    /*  Helpers                                                            */
    /* ------------------------------------------------------------------ */

    /** A verified customer login and profile; the email follows the name. */
    private function customerAccount(string $first, string $last, int $n): Customer
    {
        $email = strtolower(str_replace(' ', '', "{$first}.{$last}")).'@example.com';
        $user = User::query()->updateOrCreate(['email' => $email], [
            'name' => "{$first} {$last}",
            'password' => self::PASSWORD,
            'email_verified_at' => now(),
            'role' => Role::Customer,
        ]);

        $customer = Customer::query()->firstOrCreate(['user_id' => $user->id], [
            'first_name' => $first,
            'last_name' => $last,
            'company_name' => 'Sample Mall Marketing',
            'contact_number' => '0917'.str_pad((string) (5550100 + $n), 7, '0', STR_PAD_LEFT),
            'address' => 'Metro Manila',
        ]);
        $customer->setRelation('user', $user);

        return $customer;
    }

    /** The active staff member with this login role. */
    private function staff(Role $role): ?Employee
    {
        return Employee::query()
            ->with('user')
            ->where('employee_status', Employee::STATUS_ACTIVE)
            ->whereHas('user', fn ($q) => $q->where('role_id', UserRole::idFor($role->value)))
            ->orderBy('employee_id')
            ->first();
    }

    /** The first active Head with this position (field staff have no login). */
    private function head(string $position): ?Employee
    {
        return Employee::query()
            ->where('employee_status', Employee::STATUS_ACTIVE)
            ->whereHas('position', fn ($q) => $q->where('position_name', $position))
            ->orderBy('employee_id')
            ->first();
    }

    private function status(Project $project, string $status): void
    {
        $project->update(['current_status_id' => ProjectStatus::idFor($status)]);
    }

    private function code(Project $project): string
    {
        return (string) $project->refresh()->project_code;
    }

    /** A date some days from today, at a time. */
    private function day(int $days, string $time): Carbon
    {
        [$h, $m] = array_map('intval', explode(':', $time));

        return $this->today->copy()->addDays($days)->setTime($h, $m);
    }

    /** The day itself, or the next one that is not a Sunday or a holiday. */
    private function openDay(CarbonInterface $day): CarbonInterface
    {
        while ($day->isSunday() || Holidays::isHoliday($day)) {
            $day = $day->copy()->addDay();
        }

        return $day;
    }

    private function folder(Project $project, string $part): string
    {
        return sprintf('customers/%d/projects/%d/%s', $project->serviceRequest->customer_id, $project->project_id, $part);
    }

    /** Copies a sample file to the storage (the Supabase bucket) and returns its path. */
    private function put(string $path, string $sample): string
    {
        Storage::put($path, (string) file_get_contents(self::SAMPLES.'/'.$sample));

        return $path;
    }

    private function attach(AppointmentOutcome $outcome, string $folder, string $sample, string $type): void
    {
        $outcome->files()->create([
            'file_type' => $type,
            'file_name' => $sample,
            'file_path' => $this->put("{$folder}/{$sample}", $sample),
        ]);
    }

    private function proposalFile(DesignProposal $proposal, string $folder, string $sample, string $category): void
    {
        $proposal->files()->create([
            'file_category' => $category,
            'file_name' => $sample,
            'file_path' => $this->put("{$folder}/{$sample}", $sample),
            'is_current' => true,
        ]);
    }

    /** A made-up signature on the 600×200 pad: a looping stroke and an underline. */
    private function signature(): array
    {
        $loop = [];
        for ($i = 0; $i <= 120; $i++) {
            $t = $i / 120;
            $loop[] = [round(60 + $t * 420, 1), round(max(5, min(195, 105 - 38 * sin($t * 14) * (1 - $t * 0.5) - 10 * cos($t * 5))), 1)];
        }

        return [$loop, [[90.0, 160.0], [200.0, 152.0], [320.0, 150.0], [450.0, 146.0], [520.0, 140.0]]];
    }
}
