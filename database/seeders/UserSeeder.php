<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        // Never create fake accounts on a real server.
        if (app()->environment('production')) {
            $this->command?->warn('Skipped: fake accounts are not created in production.');

            return;
        }

        // FAKE accounts for local testing only.
        // Two accounts per role, so the demo can show each role's own data.
        // Department = the program each staff member handles. Students' programs are set in DemoDataSeeder.
        $users = [
            ['System Administrator', 'admin@sies.test', 'admin', null],
            ['Paolo Mendoza', 'admin2@sies.test', 'admin', null],
            ['Registrar Admin', 'registrar@sies.test', 'registrar', 'Information Technology'],   // BSIT students
            ['Andrea Villanueva', 'registrar2@sies.test', 'registrar', 'Computer Science'],      // BSCS students
            ['Maria Santos', 'teacher@sies.test', 'teacher', 'Information Technology'],          // BSIT classes
            ['Daniel Cruz', 'teacher2@sies.test', 'teacher', 'Computer Science'],                // BSCS classes
            ['Alex Rivera', 'student@sies.test', 'student', null],                               // BSIT student
            ['Jaime Lee', 'student2@sies.test', 'student', null],                                // BSCS student
        ];

        foreach ($users as [$name, $email, $role, $department]) {
            $user = User::firstOrNew(['email' => $email]);
            $user->forceFill([
                'name' => $name,
                'password' => Hash::make('Sies-Test-2026!'),
                'role' => $role,
                'department' => $department,
                'is_active' => true,
                'email_verified_at' => now(),
            ])->save();
        }
    }
}
