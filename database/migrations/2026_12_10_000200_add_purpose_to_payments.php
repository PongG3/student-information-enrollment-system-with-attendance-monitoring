<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What a payment is for (down payment, midterm installment, ...). Payments recorded before this count as tuition. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->string('purpose', 20)->default('tuition')->after('amount');
            $table->string('purpose_note', 100)->nullable()->after('purpose');   // what "Other" is
        });
        DB::table('payments')->whereNull('purpose')->update(['purpose' => 'tuition']);
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn(['purpose', 'purpose_note']);
        });
    }
};
