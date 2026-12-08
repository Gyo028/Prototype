<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The venue's place on the map, when the customer picks it from the venue
     * suggestions (Google Places): its place id and coordinates. A venue typed by
     * hand has none.
     */
    public function up(): void
    {
        Schema::table('service_requests', function (Blueprint $table) {
            $table->string('venue_place_id', 255)->nullable()->after('venue');
            $table->decimal('venue_latitude', 10, 7)->nullable()->after('venue_place_id');
            $table->decimal('venue_longitude', 10, 7)->nullable()->after('venue_latitude');
        });
    }

    public function down(): void
    {
        Schema::table('service_requests', function (Blueprint $table) {
            $table->dropColumn(['venue_place_id', 'venue_latitude', 'venue_longitude']);
        });
    }
};
