<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Moving an event to a later date (for causes beyond either party's control).
 *
 *  - event_date_changes: each move, with the old and new dates, the reason, who moved it
 *    and when. The signed contract stays as it is; this is the record of the change.
 *  - project_schedules.needs_reschedule: set on an installation that was scheduled for the
 *    old date, until the Project Manager reschedules it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('event_date_changes', function (Blueprint $table) {
            $table->id('change_id');
            $table->foreignId('project_id')->constrained('projects', 'project_id')->cascadeOnDelete();
            $table->date('old_start_date');
            $table->date('old_end_date');
            $table->date('new_start_date');
            $table->date('new_end_date');
            $table->string('reason', 500);
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('changed_at');

            $table->index(['project_id', 'change_id']);
        });

        Schema::table('project_schedules', function (Blueprint $table) {
            $table->boolean('needs_reschedule')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('project_schedules', function (Blueprint $table) {
            $table->dropColumn('needs_reschedule');
        });
        Schema::dropIfExists('event_date_changes');
    }
};
