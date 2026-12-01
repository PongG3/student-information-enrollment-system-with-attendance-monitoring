<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The same subject can differ from one program's curriculum to another: BSIT takes ITEC 80 as 2 lec + 1 lab with
 * 3rd year standing, BSCS as 3 lec after ITEC 85; DCIT 25 needs DCIT 50 in BSIT but DCIT 23 in BSCS.
 *
 * So each curriculum entry (program_subject) can hold its own units, contact hours and year standing (empty =
 * the subject's own), its own prerequisites (curriculum_prerequisites, used when own_prerequisites is set), and
 * its course group for the curriculum summary (General Education, Common, Professional, Elective...).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('program_subject', function (Blueprint $table) {
            $table->decimal('lec_units', 4, 1)->nullable()->after('sort_order');
            $table->decimal('lab_units', 4, 1)->nullable()->after('lec_units');
            $table->unsignedTinyInteger('lec_hours')->nullable()->after('lab_units');
            $table->unsignedTinyInteger('lab_hours')->nullable()->after('lec_hours');
            $table->unsignedTinyInteger('standing_year')->nullable()->after('lab_hours');
            $table->boolean('own_prerequisites')->default(false)->after('standing_year');
            $table->string('course_group', 30)->nullable()->after('own_prerequisites');
        });

        Schema::create('curriculum_prerequisites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('program_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->foreignId('prerequisite_id')->constrained('subjects')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['program_id', 'subject_id', 'prerequisite_id'], 'curriculum_prerequisite_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('curriculum_prerequisites');
        Schema::table('program_subject', fn (Blueprint $table) => $table->dropColumn(
            ['lec_units', 'lab_units', 'lec_hours', 'lab_hours', 'standing_year', 'own_prerequisites', 'course_group']));
    }
};
