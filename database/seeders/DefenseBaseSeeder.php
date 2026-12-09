<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Step 1 of the defense demo: an empty system with only what the business sets up once.
 *
 *  - The Technical Admin login (technical_admin@example.com, password "password"),
 *    who then creates the staff accounts with their real Gmail addresses.
 *  - The website content and the service and layout asset catalog.
 *
 * Run on a fresh database:
 *   php artisan migrate:fresh --seed --seeder=DefenseBaseSeeder
 * Then create the staff in Technical Admin and run DefenseDemoSeeder.
 */
class DefenseBaseSeeder extends Seeder
{
    public function run(): void
    {
        User::query()->updateOrCreate(
            ['email' => Role::TechnicalAdmin->value.'@example.com'],
            [
                'name' => Role::TechnicalAdmin->label(),
                'password' => 'password',
                'email_verified_at' => now(),
                'role' => Role::TechnicalAdmin,
            ],
        );

        $this->call(WebsiteContentSeeder::class);
        $this->call(ServiceAssetSeeder::class);

        $this->command?->info('Base ready. Sign in as technical_admin@example.com (password: password),');
        $this->command?->info('create the staff accounts, then run: php artisan db:seed --class=DefenseDemoSeeder');
    }
}
