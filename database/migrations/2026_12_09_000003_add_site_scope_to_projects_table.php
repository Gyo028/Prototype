<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What the team does at the venue, chosen by the Project Manager when scheduling the
     * installation of a custom project: setup_pullout (set up, then egress on the last day),
     * setup_only (set up; the client keeps the decor, so no egress) or delivery (drop off
     * the fabricated items; the stage is called Delivery, no egress). Standard events are
     * always setup_pullout.
     */
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->string('site_scope', 20)->default('setup_pullout')->after('ocular_visit_required');
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn('site_scope');
        });
    }
};
