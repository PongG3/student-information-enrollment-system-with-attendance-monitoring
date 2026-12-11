<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The student's year level and block when the enrollment was made, so a past term's registration form, report
 * of grades and statement keep showing "Year 1 · BSIT 1-A" after the student is promoted to year 2.
 * Existing enrollments take the student's current year level and block.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enrollments', function (Blueprint $table) {
            $table->unsignedTinyInteger('year_level')->nullable()->after('status');
            $table->string('section', 10)->nullable()->after('year_level');
        });

        DB::table('students')->select(['id', 'year_level', 'section'])->orderBy('id')->chunk(500, function ($students) {
            foreach ($students as $student) {
                DB::table('enrollments')->where('student_id', $student->id)->whereNull('year_level')
                    ->update(['year_level' => $student->year_level, 'section' => $student->section]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('enrollments', function (Blueprint $table) {
            $table->dropColumn(['year_level', 'section']);
        });
    }
};
