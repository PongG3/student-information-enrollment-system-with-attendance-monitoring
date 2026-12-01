<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The year level a subject is taken in. A major subject has it per program (CS102 can be Year 1 in BSCS and
 * Year 2 in BSIT); a minor (general) subject has one for every program. Empty means any year.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('program_subject', function (Blueprint $table) {
            $table->unsignedTinyInteger('year_level')->nullable()->after('subject_id');
        });
        Schema::table('subjects', function (Blueprint $table) {
            $table->unsignedTinyInteger('year_level')->nullable()->after('category');
        });
    }

    public function down(): void
    {
        Schema::table('program_subject', fn (Blueprint $table) => $table->dropColumn('year_level'));
        Schema::table('subjects', fn (Blueprint $table) => $table->dropColumn('year_level'));
    }
};
