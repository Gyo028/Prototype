<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Which part of the quotation a line belongs to: "decor" (the Design Specialist's
     * design and decor lines) or "logistics" (the logistics and venue costs the Project
     * Manager adds when finalizing, such as the ingress/egress fee). Existing lines are decor.
     */
    public function up(): void
    {
        Schema::table('design_proposal_items', function (Blueprint $table) {
            $table->string('section', 20)->default('decor')->after('design_proposal_id');
        });
    }

    public function down(): void
    {
        Schema::table('design_proposal_items', function (Blueprint $table) {
            $table->dropColumn('section');
        });
    }
};
