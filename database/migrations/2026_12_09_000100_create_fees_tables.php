<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fees: what each term costs (per unit, per term, per laboratory subject), what students paid (one row per official
 * receipt, voided instead of deleted), discounts and other charges per student, and the two payment due dates.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('term_id')->constrained()->cascadeOnDelete();
            $table->foreignId('program_id')->nullable()->constrained()->cascadeOnDelete();   // empty: every program
            $table->string('name', 100);
            $table->string('basis', 20);   // per_unit, per_term, per_lab_subject
            $table->decimal('amount', 10, 2);
            $table->timestamps();
        });

        Schema::create('fee_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->foreignId('term_id')->constrained()->restrictOnDelete();
            $table->string('label', 100);
            $table->decimal('amount', 10, 2);   // below zero: a discount or scholarship; above: an added charge
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->foreignId('term_id')->constrained()->restrictOnDelete();
            $table->string('receipt_number', 30)->unique();
            $table->decimal('amount', 10, 2);
            $table->date('paid_on');
            $table->string('method', 20);
            $table->string('reference', 60)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason', 255)->nullable();
            $table->timestamps();
            $table->index(['student_id', 'term_id']);
            $table->index('paid_on');
        });

        Schema::table('terms', function (Blueprint $table) {
            $table->date('midterm_payment_due_on')->nullable()->after('grades_due_on');
            $table->date('final_payment_due_on')->nullable()->after('midterm_payment_due_on');
        });
    }

    public function down(): void
    {
        Schema::table('terms', function (Blueprint $table) {
            $table->dropColumn(['midterm_payment_due_on', 'final_payment_due_on']);
        });
        Schema::dropIfExists('payments');
        Schema::dropIfExists('fee_adjustments');
        Schema::dropIfExists('fees');
    }
};
