<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Contract corrections before signing.
 *
 *  - status 'replaced': an unsigned version superseded by a corrected one (the
 *    Project Manager edited the event details, or the customer updated My Profile).
 *  - replaced_reason: why it was replaced, shown with the earlier versions.
 *  - correction_note / correction_requested_at: what the customer reported as
 *    wrong in the unsigned contract, kept on the version it was reported on.
 *
 * PostgreSQL (Supabase): Laravel's enum is a varchar with a check constraint, so
 * the constraint is swapped. SQLite (tests): the column is rebuilt with ->change().
 */
return new class extends Migration
{
    private const BEFORE = ['issued', 'signed', 'verified', 'rejected'];

    private const AFTER = ['issued', 'signed', 'verified', 'rejected', 'replaced'];

    public function up(): void
    {
        $this->statuses(self::AFTER);

        Schema::table('contracts', function (Blueprint $table) {
            $table->text('replaced_reason')->nullable()->after('rejection_reason');
            $table->text('correction_note')->nullable()->after('replaced_reason');
            $table->timestamp('correction_requested_at')->nullable()->after('correction_note');
        });
    }

    public function down(): void
    {
        Schema::table('contracts', function (Blueprint $table) {
            $table->dropColumn(['replaced_reason', 'correction_note', 'correction_requested_at']);
        });

        DB::table('contracts')->where('status', 'replaced')->update(['status' => 'rejected']);
        $this->statuses(self::BEFORE);
    }

    /** @param  list<string>  $values */
    private function statuses(array $values): void
    {
        if (DB::getDriverName() === 'pgsql') {
            $list = implode(', ', array_map(fn (string $v) => "'{$v}'", $values));
            DB::statement('ALTER TABLE contracts DROP CONSTRAINT IF EXISTS contracts_status_check');
            DB::statement("ALTER TABLE contracts ADD CONSTRAINT contracts_status_check CHECK (status::text IN ({$list}))");

            return;
        }

        Schema::table('contracts', fn (Blueprint $table) => $table->enum('status', $values)->default('issued')->change());
    }
};
