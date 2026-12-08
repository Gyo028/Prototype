<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Our team can ask for a site access document the customer has not sent yet
 * (ProjectManager\OcularVisitController::requestDocuments). The request is a
 * site_access_documents row with the status 'requested' and no file yet; the
 * reason is in remarks. The customer's upload replaces it like any other file.
 *
 *  - status: adds 'requested' (submitted | approved | rejected | requested)
 *  - file_name, file_path: nullable (a request has no file)
 *
 * PostgreSQL (Supabase): Laravel's enum is a varchar with a check constraint, so the
 * constraint is swapped. SQLite (tests): the columns are rebuilt with ->change().
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->statuses(['submitted', 'approved', 'rejected', 'requested'], nullableFile: true);
    }

    public function down(): void
    {
        DB::table('site_access_documents')->where('status', 'requested')->delete();
        $this->statuses(['submitted', 'approved', 'rejected'], nullableFile: false);
    }

    /** @param  list<string>  $statuses */
    private function statuses(array $statuses, bool $nullableFile): void
    {
        if (DB::getDriverName() === 'pgsql') {
            $list = implode(', ', array_map(fn (string $v) => "'{$v}'", $statuses));
            $null = $nullableFile ? 'DROP NOT NULL' : 'SET NOT NULL';

            DB::statement('ALTER TABLE site_access_documents DROP CONSTRAINT IF EXISTS site_access_documents_status_check');
            DB::statement("ALTER TABLE site_access_documents ADD CONSTRAINT site_access_documents_status_check CHECK (status::text IN ({$list}))");
            DB::statement("ALTER TABLE site_access_documents ALTER COLUMN file_name {$null}");
            DB::statement("ALTER TABLE site_access_documents ALTER COLUMN file_path {$null}");

            return;
        }

        Schema::table('site_access_documents', function (Blueprint $table) use ($statuses, $nullableFile) {
            $table->enum('status', $statuses)->default('submitted')->change();
            $table->string('file_name', 255)->nullable($nullableFile)->change();
            $table->string('file_path', 500)->nullable($nullableFile)->change();
        });
    }
};
