<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Design Specialist: a short note to the Project Manager with each version
     * (e.g. "Lowered the arch per the customer's request"). Staff only: the customer never
     * sees it. Optional, up to 1,000 characters (the same as review remarks).
     */
    public function up(): void
    {
        Schema::table('design_proposals', function (Blueprint $table) {
            $table->text('designer_notes')->nullable()->after('external_link');
        });
    }

    public function down(): void
    {
        Schema::table('design_proposals', function (Blueprint $table) {
            $table->dropColumn('designer_notes');
        });
    }
};
