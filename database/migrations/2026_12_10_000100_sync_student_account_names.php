<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Student accounts copied the record's name once, when the account was made. Records whose name was corrected
 * later still showed the old name on the account (top bar, emails). Bring every one in step with its record;
 * from now on the Student model keeps them in step.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('students')->join('users', 'users.id', '=', 'students.user_id')
            ->where('users.role', 'student')
            ->select('users.id', 'users.name', 'students.first_name', 'students.last_name')
            ->orderBy('users.id')
            ->each(function ($row) {
                $name = trim($row->first_name . ' ' . $row->last_name);
                if ($name !== '' && $row->name !== $name) {
                    DB::table('users')->where('id', $row->id)->update(['name' => $name, 'updated_at' => now()]);
                }
            });
    }

    public function down(): void
    {
        // Nothing to undo: the old names were out of date.
    }
};
