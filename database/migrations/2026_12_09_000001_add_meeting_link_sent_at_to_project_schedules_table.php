<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * When the meeting link of an online consultation was last emailed to the customer,
     * so the Project Manager sees that it went out and when.
     */
    public function up(): void
    {
        Schema::table('project_schedules', function (Blueprint $table) {
            $table->timestamp('meeting_link_sent_at')->nullable()->after('meeting_link');
        });
    }

    public function down(): void
    {
        Schema::table('project_schedules', function (Blueprint $table) {
            $table->dropColumn('meeting_link_sent_at');
        });
    }
};
