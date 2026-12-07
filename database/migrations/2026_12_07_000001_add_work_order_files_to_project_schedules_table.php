<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Work order files on a fabrication or installation schedule.
 *
 *  - instructions_file_name / instructions_file_path: the Project Manager's instructions
 *    for the Head (PDF or DOCX), attached to the work order email. A rescheduled
 *    stage keeps the same file unless a new one is uploaded.
 *  - work_order_pdf_path: the generated work order PDF, attached to the same email.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_schedules', function (Blueprint $table) {
            $table->string('instructions_file_name', 255)->nullable();
            $table->string('instructions_file_path', 500)->nullable();
            $table->string('work_order_pdf_path', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('project_schedules', function (Blueprint $table) {
            $table->dropColumn(['instructions_file_name', 'instructions_file_path', 'work_order_pdf_path']);
        });
    }
};
