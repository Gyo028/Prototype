<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Design Specialist > Assigned Projects: the table shows the design
     * deadline instead of the event date. Set by the Project Manager when assigning
     * the Design Specialist (PM side to be built later), so it stays empty until then.
     */
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->date('design_deadline')->nullable()->after('design_assigned_at');
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn('design_deadline');
        });
    }
};
