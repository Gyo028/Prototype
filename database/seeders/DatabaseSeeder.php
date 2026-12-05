<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * The extra customer accounts (SampleCustomersSeeder). Left out of the
     * automated tests by default, which count the sample data of
     * customer@example.com; a test that needs them sets this to true.
     */
    public static ?bool $withSampleCustomers = null;

    /**
     * The demo data added on Dec 5: the Design Specialist's demo projects (one per design
     * state) and the outcomes of the held consultations. Left out of the automated tests by
     * default, like the sample customers; a test that needs them sets this to true.
     */
    public static ?bool $withDemoData = null;

    /**
     * One verified test account per role, e.g. technical_admin@example.com.
     * Password for all of them: "password". Safe to run more than once.
     * Change or remove these before the system is used with real data.
     */
    public function run(): void
    {
        foreach (Role::cases() as $role) {
            User::query()->updateOrCreate(
                ['email' => $role->value.'@example.com'],
                [
                    'name' => $role->label(),
                    'password' => 'password',
                    'email_verified_at' => now(),
                    'role' => $role,
                ],
            );
        }
        $this->call(WebsiteContentSeeder::class);
        $this->call(ServiceAssetSeeder::class);
        $this->call(CustomerSeeder::class);
        $this->call(StaffEmployeeSeeder::class);
        $this->call(ProjectSeeder::class);

        if (self::$withSampleCustomers ?? ! app()->runningUnitTests()) {
            // Before ReservationFeeSeeder and the rest, so their projects get bills, designs, contracts…
            $this->call(SampleCustomersSeeder::class);
        }

        $demo = self::$withDemoData ?? ! app()->runningUnitTests();
        if ($demo) {
            // The Design Specialist demo projects: before ReservationFeeSeeder and SiteAssessmentSeeder,
            // so they get a paid reservation fee and a site assessment like the other samples.
            $this->call(DesignSpecialistSampleSeeder::class);
        }

        $this->call(ReservationFeeSeeder::class);
        $this->call(SiteAccessDocumentSeeder::class);
        $this->call(SiteAssessmentSeeder::class);
        $this->call(DesignProposalSeeder::class);

        if ($demo) {
            // After SiteAssessmentSeeder (which skips once any outcome exists) and DesignProposalSeeder.
            $this->call(ConsultationOutcomeSeeder::class);
            $this->call(DesignSpecialistProposalSeeder::class);
        }

        $this->call(ContractSeeder::class);
        $this->call(ExecutionSeeder::class);
    }
}