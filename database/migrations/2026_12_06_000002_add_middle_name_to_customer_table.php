<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An optional middle name or initial, added by the customer in My Profile
 * (registration asks only for the first and last name). It is part of the
 * name printed on the contract.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer', function (Blueprint $table) {
            $table->string('middle_name', 50)->nullable()->after('first_name');
        });
    }

    public function down(): void
    {
        Schema::table('customer', function (Blueprint $table) {
            $table->dropColumn('middle_name');
        });
    }
};
