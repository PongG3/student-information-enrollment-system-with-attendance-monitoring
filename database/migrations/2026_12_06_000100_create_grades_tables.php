<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Grades on the 1.00–5.00 scale. Each class has one grade sheet: the teacher enters a midterm and a final grade for
 * every enrolled student (or INC / DRP), submits it, and the registrar approves it (then students see the grades)
 * or returns it with a note. Approved grades decide which prerequisites a student has passed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('grade_sheets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('class_offering_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('status', 20)->default('draft');   // draft, submitted, approved, returned
            $table->foreignId('submitted_by')->nullable()->constrained('users');
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users');
            $table->timestamp('reviewed_at')->nullable();
            $table->string('return_note', 255)->nullable();
            $table->timestamps();
            $table->index('status');
        });

        Schema::create('grades', function (Blueprint $table) {
            $table->id();
            $table->foreignId('enrollment_id')->unique()->constrained()->cascadeOnDelete();
            $table->decimal('midterm', 4, 2)->nullable();
            $table->decimal('final', 4, 2)->nullable();
            $table->string('special', 3)->nullable();         // INC or DRP instead of grades
            $table->decimal('rating', 4, 2)->nullable();       // final rating, from the two grades
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('grades');
        Schema::dropIfExists('grade_sheets');
    }
};
