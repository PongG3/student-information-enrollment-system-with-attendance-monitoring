<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\ClassOffering;
use App\Models\Enrollment;
use App\Models\Grade;
use App\Models\Student;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoClassmatesSeeder;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The demo classmates fill every open class to 25 enrolled, add only, and change nothing on a second run. */
class DemoClassmatesSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_class_gets_25_and_nothing_existing_changes(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DemoDataSeeder::class);   // also calls the classmates seeder

        $classes = ClassOffering::where('status', 'open')->get();
        $this->assertNotEmpty($classes);
        foreach ($classes as $class) {
            $this->assertSame(25, $class->enrollments()->where('status', Enrollment::STATUS_ENROLLED)->count(), $class->class_code);
        }

        // The two original students keep their own enrollments; the submitted sheet is complete.
        $this->assertSame(['2026-0001', '2026-0002'], Student::where('email', 'not like', '%@classmates.sies.test')->orderBy('student_number')->pluck('student_number')->all());
        $this->assertGreaterThan(0, AttendanceRecord::whereIn('student_id', Student::where('email', 'like', '%@classmates.sies.test')->select('id'))->count());

        // The Enrollment Requests tabs count students, not class enrollments.
        $enrolledStudents = Enrollment::where('status', Enrollment::STATUS_ENROLLED)->distinct()->count('student_id');
        $this->assertLessThan(Enrollment::where('status', Enrollment::STATUS_ENROLLED)->count(), $enrolledStudents);
        $this->actingAs(\App\Models\User::where('email', 'registrar@sies.test')->first())
            ->get(route('enrollments.index', ['status' => 'enrolled']))->assertOk()
            ->assertSee('Enrolled <span class="status-tab-count">' . $enrolledStudents . '</span>', false)
            ->assertSee('All <span class="status-tab-count">' . Enrollment::distinct()->count('student_id') . '</span>', false);

        // Running again adds nothing and changes nothing.
        $before = [Student::count(), Enrollment::count(), AttendanceRecord::count(), Grade::count(), md5(json_encode(DB::table('enrollments')->orderBy('id')->get()))];
        $this->seed(DemoClassmatesSeeder::class);
        $this->assertSame($before, [Student::count(), Enrollment::count(), AttendanceRecord::count(), Grade::count(), md5(json_encode(DB::table('enrollments')->orderBy('id')->get()))]);
    }
}
