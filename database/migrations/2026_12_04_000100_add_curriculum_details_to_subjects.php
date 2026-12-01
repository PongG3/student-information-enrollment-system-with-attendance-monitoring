<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Curriculum details, as on the school's curriculum sheet:
 * - subjects: credit units and contact hours split into lecture and laboratory, non-credit subjects (e.g. an
 *   institutional orientation, shown as [1]), and a year standing some subjects need ("3rd year standing").
 * - program_subject (a program's curriculum): the semester the subject is taken (1st, 2nd, or 3 = mid-year), next
 *   to its year level. Minor (general) subjects may now have rows too: they only place the subject in that
 *   program's curriculum, and the subject stays open to every program.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subjects', function (Blueprint $table) {
            $table->decimal('lec_units', 4, 1)->default(0)->after('units');
            $table->decimal('lab_units', 4, 1)->default(0)->after('lec_units');
            $table->unsignedTinyInteger('lec_hours')->default(0)->after('lab_units');
            $table->unsignedTinyInteger('lab_hours')->default(0)->after('lec_hours');
            $table->boolean('is_credit')->default(true)->after('lab_hours');
            $table->unsignedTinyInteger('standing_year')->nullable()->after('year_level');
        });
        // Existing subjects: all their units are lecture units, one contact hour per unit.
        foreach (DB::table('subjects')->get(['id', 'units']) as $subject) {
            DB::table('subjects')->where('id', $subject->id)->update(['lec_units' => $subject->units, 'lec_hours' => (int) round((float) $subject->units)]);
        }

        Schema::table('program_subject', function (Blueprint $table) {
            $table->unsignedTinyInteger('semester')->nullable()->after('year_level');
            $table->unsignedSmallInteger('sort_order')->default(0)->after('semester');   // order within the semester, as on the sheet
        });
    }

    public function down(): void
    {
        Schema::table('program_subject', fn (Blueprint $table) => $table->dropColumn(['semester', 'sort_order']));
        Schema::table('subjects', fn (Blueprint $table) => $table->dropColumn(['lec_units', 'lab_units', 'lec_hours', 'lab_hours', 'is_credit', 'standing_year']));
    }
};
