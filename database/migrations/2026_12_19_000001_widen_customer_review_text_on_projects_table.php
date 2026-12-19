<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Customer reviews: the written review holds up to 500 characters, and featured reviews
 * (shown on the website, newest first) are found through an index.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->string('customer_review_text', 500)->nullable()->change();
            $table->index(['featured_on_website', 'customer_reviewed_at'], 'projects_featured_reviews_index');
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropIndex('projects_featured_reviews_index');
            $table->string('customer_review_text', 255)->nullable()->change();
        });
    }
};
