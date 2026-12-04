<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Speed. On PostgreSQL a foreign key gets no index of
     * its own, so these lookups would scan the whole table as it grows:
     *   - Assigned Projects: projects of one Design Specialist (projects.design_specialist_id);
     *   - a version's pop-up and the Project Manager / Owner review: the lines and files of
     *     one design proposal (design_proposal_items / design_proposal_files.design_proposal_id).
     * design_proposals.project_id is already covered by its unique (project_id, version_number).
     */
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->index('design_specialist_id');
        });
        Schema::table('design_proposal_items', function (Blueprint $table) {
            $table->index('design_proposal_id');
        });
        Schema::table('design_proposal_files', function (Blueprint $table) {
            $table->index('design_proposal_id');
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropIndex(['design_specialist_id']);
        });
        Schema::table('design_proposal_items', function (Blueprint $table) {
            $table->dropIndex(['design_proposal_id']);
        });
        Schema::table('design_proposal_files', function (Blueprint $table) {
            $table->dropIndex(['design_proposal_id']);
        });
    }
};
