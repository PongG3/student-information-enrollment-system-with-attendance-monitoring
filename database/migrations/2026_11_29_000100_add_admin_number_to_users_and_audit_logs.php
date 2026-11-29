<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Admin ID numbers (ADM-0001, ...): every administrator gets one, and each audit log entry keeps the ID of the
 * administrator who did the action, so different admins can be told apart in the log.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('admin_number', 20)->nullable()->unique()->after('role');
        });
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->string('admin_number', 20)->nullable()->index()->after('user_role');
        });

        // Existing administrators get their numbers in the order their accounts were made.
        $n = 0;
        foreach (DB::table('users')->where('role', 'admin')->orderBy('id')->pluck('id') as $id) {
            DB::table('users')->where('id', $id)->update(['admin_number' => sprintf('ADM-%04d', ++$n)]);
        }

        // Earlier log entries of those administrators (made while they were admins) get the same ID.
        foreach (DB::table('users')->whereNotNull('admin_number')->get(['id', 'admin_number']) as $admin) {
            DB::table('audit_logs')->where('user_id', $admin->id)
                ->where(fn ($q) => $q->where('user_role', 'admin')->orWhereNull('user_role'))
                ->update(['admin_number' => $admin->admin_number]);
        }
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropIndex(['admin_number']);
            $table->dropColumn('admin_number');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['admin_number']);
            $table->dropColumn('admin_number');
        });
    }
};
