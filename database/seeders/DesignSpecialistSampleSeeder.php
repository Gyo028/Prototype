<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Customer;
use App\Models\Project;
use App\Models\ProjectSchedule;
use App\Models\ProjectStatus;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Demo projects for the Design Specialist, one per design state, so every
 * Design Specialist screen has something to show. All are assigned to
 * design_specialist@example.com, owned by four demo customers (password: "password"):
 *
 *   to_design       Wedding, ocular visit held      nothing submitted yet, due in 7 days (reference files too)
 *   draft           Corporate event                 a draft of version 1 (2D file, a line without a price, a note)
 *   pm_review       Birthday, ocular visit held     version 1 with the Project Manager
 *   owner_review    Custom mall project             version 1 approved by the PM, with the Owner
 *   revision_pm     Debut                           version 1 returned by the PM; the deadline has passed
 *   revision_owner  Wedding, ocular visit held      v1 returned by the PM, v2 returned by the Owner
 *   many_versions   Corporate event                 12 versions; the last one with the customer
 *
 * This seeder makes the projects (before ReservationFeeSeeder and SiteAssessmentSeeder, so
 * they get a paid reservation fee and a site assessment like the other samples);
 * DesignSpecialistProposalSeeder adds their design proposals after DesignProposalSeeder,
 * which leaves these projects alone ($plans).
 *
 * Only past appointments are added (consultations and ocular visits already held), so every
 * consultation / ocular visit slot stays free for a live booking during the demo.
 * Dates are relative to today. Skips if the demo customers already have requests.
 */
class DesignSpecialistSampleSeeder extends ProjectSeeder
{
    /** project_id => design state, for DesignSpecialistProposalSeeder (same seeding run). @var array<int, string> */
    public static array $plans = [];

    private const ACCOUNTS = [
        'andrea.santos@example.com' => ['Andrea', 'Santos', '09171230001', 'Mabini Street, Malate, Manila'],
        'miguel.ramos@example.com' => ['Miguel', 'Ramos', '09171230002', 'Ortigas Avenue, Pasig'],
        'carla.mendoza@example.com' => ['Carla', 'Mendoza', '09171230003', 'Katipunan Avenue, Quezon City'],
        'joanna.lim@example.com' => ['Joanna', 'Lim', '09171230004', 'Ayala Avenue, Makati'],
    ];

    private const SAMPLES = __DIR__.'/samples';

    public function run(): void
    {
        $projectManager = $this->employeeFor(Role::ProjectManager);
        $designSpecialist = $this->employeeFor(Role::DesignSpecialist);

        if ($projectManager === null || $designSpecialist === null) {
            return;
        }

        $this->today = Carbon::today();
        $this->projectManager = $projectManager;
        $this->designSpecialist = $designSpecialist;

        $customers = [];
        foreach (self::ACCOUNTS as $email => [$first, $last, $phone, $address]) {
            $customers[$email] = $this->account($email, $first, $last, $phone, $address);
        }

        if (collect($customers)->contains(fn (Customer $c) => $c->serviceRequests()->exists())) {
            return; // already seeded
        }

        DB::transaction(function () use ($customers) {
            // to_design: a wedding, ocular visit held, assigned yesterday, due in a week.
            $this->customer = $customers['andrea.santos@example.com'];
            $project = $this->designing(
                $this->standard('Wedding', 75, '15:00', '23:00', 180, 250000, 500000, 'Hacienda Isabella, Indang, Cavite', requestedDaysAgo: 24),
                assigned: -1, deadline: 7, consultation: -16, ocular: -6,
            );
            $this->referenceFiles($project->serviceRequest);
            self::$plans[$project->project_id] = 'to_design';

            // revision_pm: a debut, no ocular visit; returned by the PM, and the deadline has passed.
            $project = $this->designing(
                $this->standard('Debut', 45, '18:00', '23:30', 120, 100000, 250000, 'Marco Polo Ortigas Ballroom, Pasig', requestedDaysAgo: 30),
                assigned: -10, deadline: -1, consultation: -20,
            );
            self::$plans[$project->project_id] = 'revision_pm';

            // draft: a corporate event, no ocular visit; a draft of version 1 is saved.
            $this->customer = $customers['miguel.ramos@example.com'];
            $project = $this->designing(
                $this->standard('Corporate', 60, '08:00', '17:00', 250, 250000, 500000, 'SMX Convention Center Aura, Taguig', requestedDaysAgo: 18),
                assigned: -4, deadline: 3, consultation: -11,
            );
            self::$plans[$project->project_id] = 'draft';

            // revision_owner: a wedding, ocular visit held; v1 returned by the PM, v2 by the Owner.
            $project = $this->designing(
                $this->standard('Wedding', 100, '16:00', '23:00', 200, 250000, 500000, 'The Glass Garden, Pasig', requestedDaysAgo: 35),
                assigned: -16, deadline: 4, consultation: -27, ocular: -21,
            );
            self::$plans[$project->project_id] = 'revision_owner';

            // pm_review: a birthday, ocular visit held; version 1 with the Project Manager.
            $this->customer = $customers['carla.mendoza@example.com'];
            $project = $this->designing(
                $this->standard('Birthday', 50, '17:00', '22:00', 90, 50000, 100000, 'Blue Leaf Cosmopolitan, Quezon City', requestedDaysAgo: 22),
                assigned: -9, deadline: 2, consultation: -15, ocular: -12,
            );
            self::$plans[$project->project_id] = 'pm_review';

            // many_versions: a corporate event, no ocular visit; 12 versions, the last with the customer.
            $project = $this->designing(
                $this->standard('Corporate', 110, '09:00', '18:00', 400, 250000, 500000, 'Marriott Grand Ballroom, Pasay', requestedDaysAgo: 60),
                assigned: -45, deadline: -5, consultation: -52,
            );
            self::$plans[$project->project_id] = 'many_versions';

            // owner_review: a custom mall project, ocular visit held; v1 approved by the PM, with the Owner.
            $this->customer = $customers['joanna.lim@example.com'];
            $project = $this->designing(
                $this->custom('Year-end sale mall activation', 80, 95, 250000, 500000, 'SM Mall of Asia Main Atrium, Pasay'),
                assigned: -12, deadline: -2, consultation: -19, ocular: -15,
            );
            self::$plans[$project->project_id] = 'owner_review';
        });
    }

    /** A Designing project with its held consultation (and ocular visit), its designer and deadline. */
    private function designing(ServiceRequest $request, int $assigned, int $deadline, int $consultation, ?int $ocular = null): Project
    {
        $project = $this->project(
            $request,
            ProjectStatus::DESIGNING,
            decision: Project::DECISION_PROCEED,
            ocular: $ocular !== null,
            assigned: $assigned,
        );
        $project->update(['design_deadline' => $this->today->copy()->addDays($deadline)->toDateString()]);

        // Held appointments only (past dates): no future slot is taken.
        $this->schedule($project, ProjectSchedule::TYPE_CONSULTATION, $consultation, '10:00', '11:00', ProjectSchedule::STATUS_COMPLETED);
        if ($ocular !== null) {
            $this->schedule($project, ProjectSchedule::TYPE_OCULAR_VISIT, $ocular, '13:00', '15:00', ProjectSchedule::STATUS_COMPLETED);
        }

        return $project;
    }

    /** Two reference images the customer attached to the request. */
    private function referenceFiles(ServiceRequest $request): void
    {
        foreach (['design-proposal/3d-render-v2.jpg' => 'mood-board.jpg', 'site-assessment/venue-stage-wall.jpg' => 'preferred-stage-look.jpg'] as $sample => $name) {
            $path = "customers/{$request->customer_id}/requests/{$request->service_request_id}/{$name}";
            Storage::put($path, file_get_contents(self::SAMPLES.'/'.$sample));
            $request->files()->create(['file_name' => $name, 'file_path' => $path]);
        }
    }

    /** The login and the customer profile. */
    private function account(string $email, string $first, string $last, string $phone, string $address): Customer
    {
        $user = User::query()->updateOrCreate(
            ['email' => $email],
            [
                'name' => "{$first} {$last}",
                'password' => 'password',
                'email_verified_at' => now(),
                'role' => Role::Customer,
            ],
        );

        return Customer::query()->firstOrCreate(
            ['user_id' => $user->id],
            ['first_name' => $first, 'last_name' => $last, 'contact_number' => $phone, 'address' => $address],
        );
    }
}
