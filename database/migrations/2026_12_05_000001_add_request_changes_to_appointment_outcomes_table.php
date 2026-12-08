<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The event details the Project Manager changed when recording a consultation,
     * kept as the customer requested them and as agreed, for example
     * {"guests": {"from": "80", "to": "90"}}. Only changed fields are stored;
     * null when nothing changed. The agreed values are saved on the service request.
     */
    public function up(): void
    {
        Schema::table('appointment_outcomes', function (Blueprint $table) {
            $table->json('request_changes')->nullable()->after('notes');
        });
    }

    public function down(): void
    {
        Schema::table('appointment_outcomes', function (Blueprint $table) {
            $table->dropColumn('request_changes');
        });
    }
};
