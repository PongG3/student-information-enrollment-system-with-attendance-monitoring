<?php

namespace Database\Seeders;

use App\Models\AcademicYear;
use App\Models\SchoolActivity;
use App\Models\Program;
use App\Models\Requirement;
use App\Models\Setting;
use App\Models\Term;
use Illuminate\Database\Seeder;

/**
 * Starting reference data. Safe to run again: existing rows are never overwritten,
 * so changes made later through the admin screens are kept.
 */
class ReferenceDataSeeder extends Seeder
{
    public function run(): void
    {
        $year = AcademicYear::firstOrCreate(
            ['name' => '2026-2027'],
            ['start_date' => '2026-08-01', 'end_date' => '2027-05-31', 'is_current' => true],
        );

        Term::firstOrCreate(
            ['academic_year_id' => $year->id, 'name' => '1st Semester'],
            ['start_date' => '2026-08-03', 'end_date' => '2026-12-18', 'is_current' => true, 'enrollment_open' => true],
        );
        Term::firstOrCreate(
            ['academic_year_id' => $year->id, 'name' => '2nd Semester'],
            ['start_date' => '2027-01-11', 'end_date' => '2027-05-28'],
        );

        foreach ([
            ['BSCS', 'BS Computer Science'],
            ['BSIT', 'BS Information Technology'],
        ] as [$code, $name]) {
            Program::firstOrCreate(['code' => $code], ['name' => $name]);
        }

        // Subjects and curricula come from BscsCurriculumSeeder and BsitCurriculumSeeder.

        foreach ([
            ['Transcript of Records / Form 138', 'Previous school record'],
            ['PSA Birth Certificate', 'Photocopy of the original'],
            ['Certificate of Good Moral Character', 'From the previous school'],
            ['2x2 ID Photo', 'Recent photo'],
        ] as [$name, $description]) {
            Requirement::firstOrCreate(['name' => $name], ['description' => $description]);
        }

        // A starting Calendar of Activities: regular holidays (no classes) and a sample school event.
        foreach ([
            ['Bonifacio Day', 'holiday', '2026-11-30', '2026-11-30', true],
            ['Christmas Break', 'holiday', '2026-12-21', '2027-01-03', true],
            ['Rizal Day', 'holiday', '2026-12-30', '2026-12-30', true],
            ['Final Examinations', 'exam', '2026-12-14', '2026-12-18', false],
        ] as [$title, $type, $start, $end, $noClasses]) {
            SchoolActivity::firstOrCreate(['title' => $title, 'start_date' => $start],
                ['type' => $type, 'end_date' => $end, 'no_classes' => $noClasses]);
        }

        // System settings (edited later on the Settings page).
        foreach ([
            'school_name' => 'School Name',
            'attendance_edit_window_days' => '7',   // teachers may edit records this many days back
            'absentee_threshold_percent' => '20',   // flag students absent more than this share
            'max_units_per_term' => '24',
            'late_counts_as_attended' => '1',       // Present and Late both count as attended
            'excused_in_percentage' => 'excluded',  // excused sessions are left out of the percentage
        ] as $name => $value) {
            Setting::firstOrCreate(['name' => $name], ['value' => $value]);
        }
    }
}
