<?php

namespace Database\Seeders;

use App\Models\AbsenceExcuse;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\ClassOffering;
use App\Models\DropReport;
use App\Models\Enrollment;
use App\Models\Grade;
use App\Models\GradeSheet;
use App\Models\Program;
use App\Models\Requirement;
use App\Models\SchoolActivity;
use App\Models\Student;
use App\Models\StudentRequirement;
use App\Models\Subject;
use App\Models\Term;
use App\Models\User;
use App\Support\GradeScale;
use App\Support\ScheduleCode;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * FAKE sample data for the demo. Never runs in production. Run with: php artisan db:seed --class=DemoDataSeeder
 *
 * Two students, one first-year block per program, and enough history to show every screen:
 *   - attendance sheets for every past class meeting (mostly present, some late or absent), with Alex over the
 *     absence limit in DCIT 22 and an accepted excuse letter;
 *   - things to approve live: Alex's pending request (GNED 02), Jaime's approved request to confirm (COSC 50),
 *     Maria's DCIT 21 grade sheet waiting for approval, Daniel's drop report for Jaime in FITT 1, Jaime's
 *     uploaded birth certificate to verify, and Jaime's excuse letter in DCIT 21 for Daniel to review;
 *   - the term's grades due date and the school's exams, holidays and events on the calendar.
 * Safe to run again: existing rows are kept, nothing is added twice.
 */
class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->warn('Skipped: demo data is never created in production.');

            return;
        }

        $term = Term::current();
        if (! $term) {
            $this->command?->warn('No current term found. Run: php artisan db:seed');

            return;
        }

        $maria = User::where('email', 'teacher@sies.test')->first();        // handles BSIT
        $daniel = User::where('email', 'teacher2@sies.test')->first();      // handles BSCS
        $registrar = User::where('email', 'registrar@sies.test')->first();  // BSIT students
        $registrar2 = User::where('email', 'registrar2@sies.test')->first() ?? $registrar;  // BSCS students

        if (! $maria || ! $daniel) {
            $this->command?->warn('Teacher test accounts missing. Run: php artisan db:seed');

            return;
        }

        $bsit = Program::where('code', 'BSIT')->first();
        $bscs = Program::where('code', 'BSCS')->first();

        // ---- Calendar: grades due date and the term's school activities (before attendance, to skip holidays) ----
        if (! $term->grades_due_on) {
            $term->update(['grades_due_on' => $term->end_date->copy()->addDays(5)]);
        }
        foreach ([
            ['Midterm Examinations', 'exam', '2026-10-05', '2026-10-09', false],
            ['All Souls\' Day', 'holiday', '2026-11-02', '2026-11-02', true],
            ['Foundation Day', 'event', '2026-09-25', '2026-09-25', true],
            ['Intramurals', 'event', '2026-11-19', '2026-11-20', true],
            ['Enrollment for the 2nd Semester', 'event', '2027-01-04', '2027-01-08', false],
        ] as [$title, $type, $start, $end, $noClasses]) {
            // Matched by day (whereDate), so a rerun finds it on any database.
            SchoolActivity::where('title', $title)->whereDate('start_date', $start)->exists()
                || SchoolActivity::create(['title' => $title, 'type' => $type, 'start_date' => $start, 'end_date' => $end, 'no_classes' => $noClasses]);
        }

        // ---- Classes: one first-year block per program ----
        // [label, subject, program, teacher, meetings]. Maria teaches BSIT 1-A, Daniel teaches BSCS 1-A.
        $offerings = [
            ['IT-1', 'DCIT 21', $bsit, $maria, [[1, '08:00', '09:30', 'Room 101'], [3, '08:00', '09:30', 'Room 101']]],
            ['IT-2', 'DCIT 22', $bsit, $maria, [[2, '10:00', '11:30', 'Lab 1'], [4, '10:00', '11:30', 'Lab 1']]],
            ['IT-3', 'GNED 02', $bsit, $maria, [[5, '09:00', '12:00', 'Room 105']]],
            ['CS-1', 'DCIT 21', $bscs, $daniel, [[1, '10:00', '11:30', 'Room 202'], [3, '10:00', '11:30', 'Room 202']]],
            ['CS-2', 'COSC 50', $bscs, $daniel, [[2, '13:00', '14:30', 'Room 203'], [4, '13:00', '14:30', 'Room 203']]],
            ['CS-3', 'GNED 05', $bscs, $daniel, [[2, '08:00', '09:30', 'Room 204'], [4, '08:00', '09:30', 'Room 204']]],
            ['CS-4', 'FITT 1', $bscs, $daniel, [[6, '08:00', '10:00', 'Gym']]],
        ];

        $classes = [];
        foreach ($offerings as [$label, $subjectCode, $program, $teacher, $meetings]) {
            $subject = Subject::where('code', $subjectCode)->first();
            if (! $subject) {
                $this->command?->warn("Subject {$subjectCode} missing. Run: php artisan db:seed (it adds the BSCS and BSIT curricula)");

                return;
            }

            // Found by term + subject + block, so running the seeder again changes nothing.
            // $label is only this seeder's name for the class; the real schedule code is generated.
            $class = ClassOffering::firstOrCreate(
                ['term_id' => $term->id, 'subject_id' => $subject->id, 'program_id' => $program->id, 'year_level' => 1, 'section' => 'A'],
                ['class_code' => ScheduleCode::next($term), 'teacher_id' => $teacher->id, 'capacity' => 40],
            );

            if ($class->wasRecentlyCreated) {
                foreach ($meetings as [$day, $start, $end, $room]) {
                    $class->meetings()->create([
                        'day_of_week' => $day, 'start_time' => $start, 'end_time' => $end, 'room' => $room,
                    ]);
                }
            }

            $classes[$label] = $class;
        }

        // ---- Students (all fake) ----
        // Only the two demo student accounts: Alex (BSIT, Registrar 1) and Jaime (BSCS, Registrar 2), both in block A.
        $people = [
            ['2026-0001', 'Alex', 'Rivera', 'Male', '2007-03-14', 'BSIT', 1],
            ['2026-0002', 'Jaime', 'Lee', 'Male', '2007-06-02', 'BSCS', 1],
        ];

        // Student login accounts (made by UserSeeder), one per student record.
        $studentAccounts = [
            '2026-0001' => User::where('email', 'student@sies.test')->first(),
            '2026-0002' => User::where('email', 'student2@sies.test')->first(),
        ];
        $students = [];

        foreach ($people as $i => [$number, $first, $last, $gender, $birth, $programCode, $year]) {
            $student = Student::firstOrCreate(
                ['student_number' => $number],
                [
                    'user_id' => ($studentAccounts[$number] ?? null)?->id,
                    'first_name' => $first,
                    'last_name' => $last,
                    'gender' => $gender,
                    'birth_date' => $birth,
                    'address' => 'Sample Street, Sample City',
                    'contact_number' => '0900-000-000' . ($i + 1),
                    'email' => strtolower($first) . '@students.sies.test',
                    'program_id' => Program::where('code', $programCode)->first()->id,
                    'year_level' => $year,
                    'section' => 'A',   // the block their classes are in (BSIT 1-A, BSCS 1-A)
                    'student_type' => 'new',
                    'previous_school' => 'Sample High School',
                ],
            );

            // Link the login account even if this student was created by an earlier run.
            $account = $studentAccounts[$number] ?? null;
            if ($account && ! $student->user_id) {
                $student->forceFill(['user_id' => $account->id])->save();
            }

            if ($student->wasRecentlyCreated) {
                // A believable parent: the family name with a common first name, mother or father in turn.
                [$parentFirst, $relationship] = [['Maria', 'Mother'], ['Jose', 'Father'], ['Elena', 'Mother'], ['Ramon', 'Father'], ['Liza', 'Mother'], ['Carlos', 'Father'], ['Teresa', 'Mother']][$i % 7];
                $student->guardians()->create([
                    'full_name' => $parentFirst . ' ' . $last,
                    'relationship' => $relationship,
                    'contact_number' => '0911-000-000' . ($i + 1),
                    'is_emergency_contact' => true,
                ]);
            }

            // Requirements: all verified, except Jaime's birth certificate, uploaded and waiting to be verified.
            $verifier = $programCode === 'BSCS' ? $registrar2 : $registrar;
            foreach (Requirement::all() as $requirement) {
                $waiting = $number === '2026-0002' && str_contains($requirement->name, 'Birth Certificate');
                StudentRequirement::firstOrCreate(
                    ['student_id' => $student->id, 'requirement_id' => $requirement->id],
                    $waiting ? [
                        'status' => StudentRequirement::STATUS_SUBMITTED,
                        'submitted_at' => now()->subDay(),
                        'file_path' => $this->demoFile('requirements', 'demo-birth-certificate-2026-0002.pdf',
                            'PSA Birth Certificate', "{$first} {$last} · {$number}"),
                        'file_name' => 'birth-certificate.pdf',
                    ] : [
                        'status' => StudentRequirement::STATUS_VERIFIED,
                        'submitted_at' => $term->start_date,
                        'verified_by' => $verifier?->id,
                        'verified_at' => $term->start_date,
                    ],
                );
            }

            $students[$number] = $student;
        }

        // ---- Enrollments in different statuses ----
        $enrollments = [
            ['2026-0001', 'IT-1', 'enrolled'],   // Alex (BSIT)
            ['2026-0001', 'IT-2', 'enrolled'],
            ['2026-0001', 'IT-3', 'pending'],    // to approve live
            ['2026-0002', 'CS-1', 'enrolled'],   // Jaime (BSCS)
            ['2026-0002', 'CS-2', 'approved'],   // to confirm live
            ['2026-0002', 'CS-3', 'enrolled'],
            ['2026-0002', 'CS-4', 'enrolled'],   // stopped attending: has a drop report
        ];

        $enrolled = [];
        foreach ($enrollments as [$number, $classCode, $status]) {
            $reviewed = $status !== 'pending';
            $staff = str_starts_with($classCode, 'CS') ? $registrar2 : $registrar;

            $enrollment = Enrollment::firstOrCreate(
                ['student_id' => $students[$number]->id, 'class_offering_id' => $classes[$classCode]->id],
                [
                    'status' => $status,
                    'requested_by' => $staff?->id,
                    'requested_at' => $term->start_date->copy()->addDays(5)->setTime(9, 0),
                    'reviewed_by' => $reviewed ? $staff?->id : null,
                    'reviewed_at' => $reviewed ? $term->start_date->copy()->addDays(6)->setTime(9, 0) : null,
                    'enrolled_at' => $status === 'enrolled' ? $term->start_date->copy()->addDays(7)->setTime(9, 0) : null,
                    'status_reason' => $status === 'rejected' ? 'Schedule conflict (sample)' : null,
                ],
            );
            if ($enrollment->status === Enrollment::STATUS_ENROLLED) {
                $enrolled[$number . '|' . $classCode] = $enrollment;
            }
        }

        // ---- Attendance: a sheet for every past meeting, up to yesterday (today's classes stay open to record live) ----
        $absences = $this->seedAttendance($term, $classes, $enrolled, ['IT-1' => $maria, 'IT-2' => $maria, 'IT-3' => $maria,
            'CS-1' => $daniel, 'CS-2' => $daniel, 'CS-3' => $daniel, 'CS-4' => $daniel]);

        // Excuse letters: Alex's first absence in DCIT 21 was excused (accepted); Jaime's latest absence in DCIT 21
        // has a letter waiting for Daniel's review.
        if ($date = $absences['2026-0001|IT-1'][0] ?? null) {
            $where = ['student_id' => $students['2026-0001']->id, 'class_offering_id' => $classes['IT-1']->id];
            if (! AbsenceExcuse::where($where)->exists()) {   // once per class, also on a rerun
                AbsenceExcuse::create($where + ['date' => $date, 'reason' => 'Fever, with a medical certificate.', 'status' => AbsenceExcuse::STATUS_ACCEPTED,
                    'reviewed_by' => $maria->id, 'reviewed_at' => Carbon::parse($date)->addDays(2)->setTime(10, 0)]);
                AttendanceRecord::whereHas('session', fn ($q) => $q->where('class_offering_id', $classes['IT-1']->id)->whereDate('session_date', $date))
                    ->where('student_id', $students['2026-0001']->id)->update(['status' => AttendanceRecord::EXCUSED, 'remarks' => 'Excuse letter accepted']);
            }
        }
        if ($date = last($absences['2026-0002|CS-1'] ?? []) ?: null) {
            $where = ['student_id' => $students['2026-0002']->id, 'class_offering_id' => $classes['CS-1']->id];
            if (! AbsenceExcuse::where($where)->exists()) {   // once per class, also on a rerun
                AbsenceExcuse::create($where + ['date' => $date, 'reason' => 'Family emergency in the province.', 'status' => AbsenceExcuse::STATUS_PENDING,
                    'file_path' => $this->demoFile('excuse-letters', 'demo-excuse-letter-2026-0002.pdf', 'Excuse letter', "Jaime Lee · absent on {$date}"),
                    'file_name' => 'excuse-letter.pdf']);
            }
        }

        // ---- Grades: Maria submitted DCIT 21 (BSIT 1-A); it waits for the registrar's approval ----
        if ($alexDcit21 = $enrolled['2026-0001|IT-1'] ?? null) {
            Grade::firstOrCreate(['enrollment_id' => $alexDcit21->id],
                ['midterm' => 1.75, 'final' => 1.50, 'rating' => GradeScale::rating(1.75, 1.50)]);
            GradeSheet::firstOrCreate(['class_offering_id' => $classes['IT-1']->id],
                ['status' => GradeSheet::SUBMITTED, 'submitted_by' => $maria->id, 'submitted_at' => now()->subDay()]);
        }

        // ---- Drop report: Daniel reports that Jaime stopped attending FITT 1; the registrar decides ----
        if ($jaimeFitt = $enrolled['2026-0002|CS-4'] ?? null) {
            DropReport::firstOrCreate(['enrollment_id' => $jaimeFitt->id],
                ['reported_by' => $daniel->id, 'reason' => 'Stopped attending', 'note' => 'Absent for the last three meetings.',
                    'status' => DropReport::PENDING]);
        }

        // ---- Section B (BSIT 1-B, BSCS 1-B), then every class filled to 25 enrolled students (adds only) ----
        $this->call(DemoSectionBSeeder::class);   // calls DemoClassmatesSeeder at the end
    }

    /**
     * Attendance sheets for every meeting from the day classes were confirmed to yesterday (holidays skipped), one
     * record per enrolled student. Mostly present, every 7th meeting late, every 9th absent; Alex misses one in four
     * DCIT 22 meetings (over the 20% limit) and Jaime the last three FITT 1 meetings.
     *
     * @return array<string, list<string>> 'number|label' => the dates the student was absent
     */
    private function seedAttendance(Term $term, array $classes, array $enrolled, array $teachers): array
    {
        $from = $term->start_date->copy()->addDays(7);
        $to = today()->subDay()->min($term->end_date);
        $noClass = SchoolActivity::noClassDays($from, $to);
        $absences = [];

        foreach ($classes as $label => $class) {
            $students = collect($enrolled)->filter(fn ($e, $key) => str_ends_with($key, '|' . $label));
            if ($students->isEmpty()) {
                continue;
            }

            $days = $class->meetings()->pluck('day_of_week')->all();
            $dates = [];
            for ($day = $from->copy(); $day->lte($to); $day->addDay()) {
                if (in_array($day->dayOfWeekIso, $days, true) && ! isset($noClass[$day->toDateString()])) {
                    $dates[] = $day->toDateString();
                }
            }

            foreach ($dates as $n => $date) {
                $session = AttendanceSession::where('class_offering_id', $class->id)->whereDate('session_date', $date)->first()
                    ?? AttendanceSession::create(['class_offering_id' => $class->id, 'session_date' => $date, 'taken_by' => $teachers[$label]->id]);

                foreach ($students as $key => $enrollment) {
                    $number = strtok($key, '|');
                    $status = match (true) {
                        $label === 'IT-2' && $number === '2026-0001' && $n % 4 === 1 => AttendanceRecord::ABSENT,
                        $label === 'CS-4' && $number === '2026-0002' && $n >= count($dates) - 3 => AttendanceRecord::ABSENT,
                        $n % 9 === 4 => AttendanceRecord::ABSENT,
                        $n % 7 === 2 => AttendanceRecord::LATE,
                        default => AttendanceRecord::PRESENT,
                    };
                    $record = AttendanceRecord::firstOrCreate(['attendance_session_id' => $session->id, 'student_id' => $enrollment->student_id],
                        ['status' => $status, 'recorded_by' => $teachers[$label]->id]);
                    if ($record->status === AttendanceRecord::ABSENT) {
                        $absences[$key][] = $date;
                    }
                }
            }
        }

        return $absences;
    }

    /** A one-page sample PDF in the private uploads folder (kept if it is already there); returns its path. */
    private function demoFile(string $folder, string $name, string $title, string $line): string
    {
        $path = "{$folder}/{$name}";
        if (! Storage::disk('local')->exists($path)) {
            $html = '<div style="font-family: DejaVu Sans, sans-serif; padding: 40px; text-align: center">'
                . '<p style="font-size: 11px; color: #b42318; letter-spacing: 2px">SAMPLE · DEMO DATA ONLY</p>'
                . '<h1 style="color: #102f55">' . e($title) . '</h1><p style="color: #5f6c80">' . e($line) . '</p></div>';
            Storage::disk('local')->put($path, Pdf::loadHTML($html)->setPaper('a4')->output());
        }

        return $path;
    }
}
