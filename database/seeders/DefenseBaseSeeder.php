<?php

namespace Database\Seeders;

use App\Models\Employee;
use App\Models\EmployeePosition;
use Illuminate\Database\Seeder;

/**
 * The defense demo setup, in one run on a fresh database:
 *
 *  - One verified test account per role (role@example.com, password "password").
 *  - Employee records for the Project Manager and Design Specialist accounts, plus a
 *    Fabrication Head and an Installation Head (field personnel, no login).
 *  - The website content and the service and layout asset catalog.
 *  - The demo projects (DefenseDemoSeeder): one custom project per step of the
 *    customer's flow, their customers, and the blocked dates for the live demo.
 *
 * Run on a fresh database, the day before or the morning of the defense:
 *   php artisan migrate:fresh --seed --seeder=DefenseBaseSeeder
 */
class DefenseBaseSeeder extends Seeder
{
    /** Field personnel: [position, first name, last name, contact number, email]. */
    private const HEADS = [
        ['Fabrication Head', 'Mark', 'Santos', '09185556666', 'fabrication_head@example.com'],
        ['Installation Head', 'Nathan', 'Garcia', '09187778888', 'installation_head@example.com'],
    ];

    public function run(): void
    {
        $this->call(RoleAccountSeeder::class);
        $this->call(WebsiteContentSeeder::class);
        $this->call(ServiceAssetSeeder::class);
        $this->call(StaffEmployeeSeeder::class);
        $this->seedHeads();

        $this->command?->info('Accounts ready: <role>@example.com, password: '.RoleAccountSeeder::PASSWORD);
        $this->command?->line('Roles: technical_admin, project_manager, design_specialist, bookkeeper, owner, customer');

        $this->call(DefenseDemoSeeder::class);
    }

    /** The Fabrication Head and Installation Head who receive the work orders by email. */
    private function seedHeads(): void
    {
        foreach (self::HEADS as [$positionName, $firstName, $lastName, $contact, $email]) {
            $positionId = EmployeePosition::query()->where('position_name', $positionName)->value('position_id');

            if ($positionId === null) {
                continue;
            }

            Employee::query()->firstOrCreate(
                ['email' => $email],
                [
                    'user_id' => null,
                    'position_id' => $positionId,
                    'first_name' => $firstName,
                    'last_name' => $lastName,
                    'contact_number' => $contact,
                    'employee_status' => Employee::STATUS_ACTIVE,
                ],
            );
        }
    }
}
