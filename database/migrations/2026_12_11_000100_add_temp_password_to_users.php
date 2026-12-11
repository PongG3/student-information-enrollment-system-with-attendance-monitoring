<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The temporary password an administrator or the registrar gave out, kept encrypted so it can be looked up again
 * (User Management) until the user chooses their own password. Cleared the moment the password changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('temp_password')->nullable()->after('password');
            $table->timestamp('temp_password_at')->nullable()->after('temp_password');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['temp_password', 'temp_password_at']);
        });
    }
};
