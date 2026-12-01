<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A teacher reports that an enrolled student stopped attending or wants to drop the class. Nothing changes until
 * the registrar (or an administrator) confirms it (the enrollment is dropped) or declines it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('drop_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('enrollment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reported_by')->constrained('users');
            $table->string('reason', 50);
            $table->string('note', 255)->nullable();
            $table->string('status', 20)->default('pending');   // pending, confirmed, declined
            $table->foreignId('decided_by')->nullable()->constrained('users');
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 255)->nullable();
            $table->timestamps();
            $table->index(['status', 'enrollment_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('drop_reports');
    }
};
