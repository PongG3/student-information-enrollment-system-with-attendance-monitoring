<?php

namespace Database\Seeders;

use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\ClassOffering;
use App\Models\Enrollment;
use App\Models\Grade;
use App\Models\Program;
use App\Models\Requirement;
use App\Models\Student;
use App\Models\StudentRequirement;
use App\Models\Term;
use App\Models\User;
use App\Support\GradeScale;
use Illuminate\Database\Seeder;

/**
 * FAKE classmates for the demo, so every class of the current term has 25 enrolled students. Never runs in
 * production. Run with: php artisan db:seed --class=DemoClassmatesSeeder (DemoDataSeeder also calls it).
 *
 * Only adds: new student records (2026-0003 onward, no login accounts), their parent, verified requirements,
 * enrollments, attendance on the class meetings already recorded, and grades in grade sheets already submitted.
 * Existing students, enrollments, sheets and grades are never changed. Safe to run again: it only tops classes up.
 */
class DemoClassmatesSeeder extends Seeder
{
    private const PER_CLASS = 25;

    private const FIRST = ['Andrea', 'Bea', 'Carlo', 'Dianne', 'Enzo', 'Francine', 'Gabriel', 'Hazel', 'Ivan', 'Janelle', 'Kyle', 'Lianne',
        'Marco', 'Nicole', 'Oliver', 'Patricia', 'Rafael', 'Sofia', 'Tristan', 'Ursula', 'Vince', 'Wendy', 'Xavier', 'Ysabel',
        'Zach', 'Angelo', 'Bianca', 'Christian', 'Danica', 'Elijah', 'Faith', 'Gian', 'Hannah', 'Isaac', 'Jasmine', 'Kenneth',
        'Louise', 'Miguel', 'Nadine', 'Paolo', 'Queenie', 'Renzo', 'Samantha', 'Timothy', 'Valerie', 'Warren', 'Yvonne', 'Zion', 'Aaron', 'Clarisse'];

    /** First names used once the list above has been used up, so no two students share a full name. */
    public const FIRST_MORE = ['Alyssa', 'Adrian', 'Camille', 'Benjamin', 'Denise', 'Cedric', 'Erika', 'Dominic', 'Frances', 'Emmanuel',
        'Gwen', 'Francis', 'Irish', 'Gerald', 'Joanna', 'Harvey', 'Katrina', 'Ian', 'Lorraine', 'Jerome', 'Mae', 'Joshua', 'Nina', 'Lance',
        'Pauline', 'Mark', 'Rica', 'Nathan', 'Shaira', 'Oscar', 'Trisha', 'Patrick', 'Vanessa', 'Ralph', 'Kimberly', 'Sean', 'Angelica',
        'Thomas', 'Bernadette', 'Victor', 'Carmela', 'Wilson', 'Diana', 'Jericho', 'Elaine', 'Allen', 'Florence', 'Bryan', 'Grace', 'Carl'];

    public const FEMALE = ['Andrea', 'Bea', 'Dianne', 'Francine', 'Hazel', 'Janelle', 'Lianne', 'Nicole', 'Patricia', 'Sofia', 'Ursula',
        'Wendy', 'Ysabel', 'Bianca', 'Danica', 'Faith', 'Hannah', 'Jasmine', 'Louise', 'Nadine', 'Queenie', 'Samantha', 'Valerie', 'Yvonne', 'Clarisse',
        'Alyssa', 'Camille', 'Denise', 'Erika', 'Frances', 'Gwen', 'Irish', 'Joanna', 'Katrina', 'Lorraine', 'Mae', 'Nina', 'Pauline', 'Rica',
        'Shaira', 'Trisha', 'Vanessa', 'Kimberly', 'Angelica', 'Bernadette', 'Carmela', 'Diana', 'Elaine', 'Florence', 'Grace'];

    public const LAST = ['Santos', 'Reyes', 'Cruz', 'Bautista', 'Ocampo', 'Garcia', 'Mendoza', 'Torres', 'Tomas', 'Andrada', 'Castillo',
        'Flores', 'Villanueva', 'Ramos', 'Aquino', 'Navarro', 'Salazar', 'Mercado', 'Dela Cruz', 'Pascual', 'Soriano', 'Domingo',
        'Valdez', 'Gonzales', 'Lopez', 'Manalo', 'Aguilar', 'De Guzman', 'Rivera', 'Javier', 'Panganiban', 'Alcantara', 'Marquez',
        'Robles', 'Santiago', 'Fernandez', 'Galang', 'Ilagan', 'Jimenez', 'Lacson', 'Macaraeg', 'Nepomuceno', 'Ortega', 'Perez',
        'Quiambao', 'Rosales', 'Sison', 'Tolentino', 'Umali', 'Vergara'];

    /** Surnames used once the list above has been used up, so students after the 50th have surnames of their own. */
    public const LAST_MORE = ['Abad', 'Agustin', 'Alvarez', 'Antonio', 'Arellano', 'Bernardo', 'Buenaventura', 'Cabrera', 'Calderon', 'Carpio',
        'Cordero', 'Corpuz', 'Dantes', 'David', 'Del Rosario', 'Diaz', 'Dizon', 'Enriquez', 'Espiritu', 'Estrada', 'Evangelista', 'Francisco',
        'Gatchalian', 'Guevarra', 'Hernandez', 'Ignacio', 'Lim', 'Lorenzo', 'Luna', 'Magbanua', 'Malonzo', 'Medina', 'Miranda', 'Morales',
        'Natividad', 'Padilla', 'Pineda', 'Quintos', 'Rodriguez', 'Roxas', 'Samonte', 'Sarmiento', 'Tan', 'Trinidad', 'Velasco', 'Yap',
        'Zamora', 'Bonifacio', 'Cayabyab', 'Lualhati'];

    /** Each town with high schools in that same town, so a student's previous school is near where they live. */
    public const SCHOOLS = [
        'Dasmariñas, Cavite' => ['Dasmariñas National High School', 'De La Salle University - Dasmariñas (SHS)'],
        'Imus, Cavite' => ['Imus National High School', 'Imus Institute of Science and Technology (SHS)'],
        'Bacoor, Cavite' => ['Bacoor National High School', 'St. Michael\'s Institute, Bacoor (SHS)'],
        'General Trias, Cavite' => ['General Trias National High School', 'Gov. Ferrer Memorial National High School'],
        'Silang, Cavite' => ['Silang National High School', 'Adventist University of the Philippines (SHS)'],
        'Trece Martires, Cavite' => ['Trece Martires City National High School', 'Trece Martires City Senior High School'],
        'Carmona, Cavite' => ['Carmona National High School', 'Carmona Senior High School'],
    ];

    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->warn('Skipped: demo data is never created in production.');

            return;
        }

        $term = Term::current();
        if (! $term) {
            $this->command?->warn('No current term found.');

            return;
        }

        $classes = ClassOffering::with(['program', 'meetings', 'gradeSheet'])->where('term_id', $term->id)
            ->where('status', ClassOffering::STATUS_OPEN)->orderBy('class_code')->get();
        $registrar = User::where('email', 'registrar@sies.test')->first();
        $registrar2 = User::where('email', 'registrar2@sies.test')->first() ?? $registrar;

        // Block students: one group per program block that has classes (BSIT 1-A, BSCS 1-A), each taking every
        // class of its block, until the emptiest class of the block reaches 25.
        $created = 0;
        foreach ($classes->whereNotNull('program_id')->groupBy(fn ($c) => $c->program_id . '|' . $c->year_level . '|' . $c->section) as $blockClasses) {
            $first = $blockClasses->first();
            $staff = $first->program->code === 'BSCS' ? $registrar2 : $registrar;
            $room = fn () => $blockClasses->map(fn ($c) => self::PER_CLASS - $this->enrolledCount($c))->max();

            // Students already in this block (made by an earlier run) who still miss one of its classes get it first.
            foreach ($this->demoStudents()->where('program_id', $first->program_id)->where('year_level', $first->year_level)->where('section', $first->section) as $student) {
                foreach ($blockClasses as $class) {
                    if ($this->enrolledCount($class) < self::PER_CLASS) {
                        $this->enroll($student, $class, $staff, $term);
                    }
                }
            }

            while ($room() > 0) {
                $student = $this->newStudent($first->program, (int) $first->year_level, $first->section, $staff, $term);
                $created++;
                foreach ($blockClasses as $class) {
                    if ($this->enrolledCount($class) < self::PER_CLASS) {
                        $this->enroll($student, $class, $staff, $term);
                    }
                }
            }
        }

        // General classes open to every program (e.g. IO 101): filled from the demo students without a time clash.
        foreach ($classes->whereNull('program_id') as $class) {
            foreach ($this->demoStudents() as $student) {
                if ($this->enrolledCount($class) >= self::PER_CLASS) {
                    break;
                }
                if (! $this->clashes($student, $class, $term)) {
                    $this->enroll($student, $class, $student->program?->code === 'BSCS' ? $registrar2 : $registrar, $term);
                }
            }
        }

        // Attendance on the meetings already recorded, and grades in grade sheets already submitted or approved.
        foreach ($classes as $class) {
            $this->fillAttendance($class);
            $this->fillGrades($class);
        }

        $this->command?->info("Demo classmates: {$created} new students; every open class now has up to " . self::PER_CLASS . ' enrolled.');
    }

    /** Students this seeder made: numbers from 2026-0003 on, with the demo email domain. */
    private function demoStudents()
    {
        return Student::with('program')->where('email', 'like', '%@classmates.sies.test')->orderBy('student_number')->get();
    }

    private function enrolledCount(ClassOffering $class): int
    {
        return $class->enrollments()->where('status', Enrollment::STATUS_ENROLLED)->count();
    }

    private function newStudent(Program $program, int $year, string $section, ?User $staff, Term $term): Student
    {
        $n = (int) substr((string) Student::withTrashed()->max('student_number'), -4) + 1;
        $number = $term->start_date->format('Y') . '-' . str_pad((string) $n, 4, '0', STR_PAD_LEFT);
        $first = self::firstName($n);
        $last = self::lastName($first, $n);
        $female = in_array($first, self::FEMALE, true);

        $town = array_keys(self::SCHOOLS)[$n % count(self::SCHOOLS)];

        $student = Student::create([
            'student_number' => $number,
            'first_name' => $first,
            'middle_name' => self::LAST[($n * 3 + 5) % count(self::LAST)],
            'last_name' => $last,
            'gender' => $female ? 'Female' : 'Male',
            'birth_date' => sprintf('%d-%02d-%02d', 2006 + $n % 3, 1 + $n % 12, 1 + ($n * 5) % 28),
            'address' => 'Blk ' . (1 + $n % 30) . ' Lot ' . (1 + ($n * 3) % 40) . ', ' . $town,
            'contact_number' => '0917-' . str_pad((string) (200 + $n), 3, '0', STR_PAD_LEFT) . '-' . str_pad((string) (1000 + $n * 37 % 9000), 4, '0', STR_PAD_LEFT),
            'email' => strtolower(str_replace(' ', '', $first . '.' . $last)) . $n . '@classmates.sies.test',
            'program_id' => $program->id,
            'year_level' => $year,
            'section' => $section,
            'student_type' => 'new',
            'status' => Student::STATUS_ACTIVE,
            'previous_school' => self::SCHOOLS[$town][intdiv($n, count(self::SCHOOLS)) % count(self::SCHOOLS[$town])],
        ]);

        // Registered before classes began (not on the day the demo data was made), so "this week" stays realistic.
        $registered = $term->start_date->copy()->subDays(14 - $n % 10)->setTime(9, 0);
        Student::whereKey($student->id)->update(['created_at' => $registered, 'updated_at' => $registered]);

        $student->guardians()->create([
            'full_name' => (['Maria', 'Jose', 'Elena', 'Ramon', 'Liza', 'Carlos', 'Teresa'][$n % 7]) . ' ' . $last,
            'relationship' => $n % 2 ? 'Mother' : 'Father',
            'contact_number' => '0918-' . str_pad((string) (300 + $n), 3, '0', STR_PAD_LEFT) . '-' . str_pad((string) (2000 + $n * 53 % 7000), 4, '0', STR_PAD_LEFT),
            'is_emergency_contact' => true,
        ]);

        foreach (Requirement::all() as $requirement) {
            StudentRequirement::firstOrCreate(['student_id' => $student->id, 'requirement_id' => $requirement->id], [
                'status' => StudentRequirement::STATUS_VERIFIED, 'submitted_at' => $term->start_date,
                'verified_by' => $staff?->id, 'verified_at' => $term->start_date,
            ]);
        }

        return $student;
    }

    /**
     * A first name no student has yet (the lists repeat every 50 students, so without this student 52 would
     * be a copy of student 2).
     */
    public static function firstName(int $n): string
    {
        // The usual pick while no student has it; after that, the first name of the second list nobody has yet.
        $used = Student::withTrashed()->pluck('first_name')->flip();
        $usual = self::FIRST[$n % count(self::FIRST)];
        if (! isset($used[$usual])) {
            return $usual;
        }
        $more = self::FIRST_MORE[$n % count(self::FIRST_MORE)];
        foreach (array_merge([$more], self::FIRST_MORE) as $name) {
            if (! isset($used[$name])) {
                return $name;
            }
        }

        return $usual;   // every name taken: uniqueLast still keeps the full name unique
    }

    /** The usual surname while nobody has it, then one from the second list nobody has, else one unique with the first name. */
    public static function lastName(string $first, int $n): string
    {
        $used = Student::withTrashed()->pluck('last_name')->flip();
        $usual = self::LAST[($n * 7) % count(self::LAST)];
        if (! isset($used[$usual])) {
            return $usual;
        }
        $start = ($n * 7) % count(self::LAST_MORE);
        for ($i = 0; $i < count(self::LAST_MORE); $i++) {
            $name = self::LAST_MORE[($start + $i) % count(self::LAST_MORE)];
            if (! isset($used[$name])) {
                return $name;
            }
        }

        return self::uniqueLast($first, ($n * 7) % count(self::LAST));
    }

    /** A last name no other student with this first name has, starting from the usual pick and trying the next ones. */
    public static function uniqueLast(string $first, int $start): string
    {
        $taken = Student::withTrashed()->where('first_name', $first)->pluck('last_name')->flip();
        for ($i = 0; $i < count(self::LAST); $i++) {
            $last = self::LAST[($start + $i * 3) % count(self::LAST)];
            if (! isset($taken[$last])) {
                return $last;
            }
        }

        return self::LAST[$start];
    }

    private function enroll(Student $student, ClassOffering $class, ?User $staff, Term $term): void
    {
        Enrollment::firstOrCreate(['student_id' => $student->id, 'class_offering_id' => $class->id], [
            'status' => Enrollment::STATUS_ENROLLED,
            'requested_by' => $staff?->id,
            'requested_at' => $term->start_date->copy()->addDays(5)->setTime(9, 0),
            'reviewed_by' => $staff?->id,
            'reviewed_at' => $term->start_date->copy()->addDays(6)->setTime(9, 0),
            'enrolled_at' => $term->start_date->copy()->addDays(7)->setTime(9, 0),
        ]);
    }

    /** Whether the class meets at the same time as one the student already has this term. */
    private function clashes(Student $student, ClassOffering $class, Term $term): bool
    {
        $mine = ClassOffering::with('meetings')->where('term_id', $term->id)
            ->whereHas('enrollments', fn ($q) => $q->where('student_id', $student->id)->whereIn('status', [Enrollment::STATUS_ENROLLED, Enrollment::STATUS_APPROVED, Enrollment::STATUS_PENDING]))
            ->get();
        foreach ($class->meetings as $a) {
            foreach ($mine->flatMap->meetings as $b) {
                if ($a->day_of_week === $b->day_of_week && substr($a->start_time, 0, 5) < substr($b->end_time, 0, 5) && substr($b->start_time, 0, 5) < substr($a->end_time, 0, 5)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Records for the demo students on the class's existing attendance sheets: mostly present, some late, a few
     * absent, varied per student so the class looks real. Sheets that already list the student are left alone.
     */
    private function fillAttendance(ClassOffering $class): void
    {
        $sessions = AttendanceSession::where('class_offering_id', $class->id)->whereNull('no_class_reason')->orderBy('session_date')->get();
        if ($sessions->isEmpty()) {
            return;
        }
        $students = Student::whereIn('id', $class->enrollments()->where('status', Enrollment::STATUS_ENROLLED)->select('student_id'))
            ->where('email', 'like', '%@classmates.sies.test')->pluck('id');

        foreach ($sessions as $i => $session) {
            foreach ($students as $studentId) {
                $seed = ($studentId * 31 + $i * 17) % 100;
                $status = match (true) {
                    $seed < 6 => AttendanceRecord::ABSENT,
                    $seed < 14 => AttendanceRecord::LATE,
                    default => AttendanceRecord::PRESENT,
                };
                AttendanceRecord::firstOrCreate(['attendance_session_id' => $session->id, 'student_id' => $studentId],
                    ['status' => $status, 'recorded_by' => $session->taken_by]);
            }
        }
    }

    /** A grade for each demo student in a grade sheet that was already submitted or approved. */
    private function fillGrades(ClassOffering $class): void
    {
        if (! $class->gradeSheet || $class->gradeSheet->status === \App\Models\GradeSheet::DRAFT) {
            return;
        }
        $enrollments = $class->enrollments()->where('status', Enrollment::STATUS_ENROLLED)
            ->whereHas('student', fn ($q) => $q->where('email', 'like', '%@classmates.sies.test'))->get();
        $scale = [1.25, 1.50, 1.50, 1.75, 1.75, 2.00, 2.00, 2.25, 2.50, 2.75];
        foreach ($enrollments as $enrollment) {
            $midterm = $scale[($enrollment->student_id * 7) % count($scale)];
            $final = $scale[($enrollment->student_id * 3 + 1) % count($scale)];
            Grade::firstOrCreate(['enrollment_id' => $enrollment->id], ['midterm' => $midterm, 'final' => $final, 'rating' => GradeScale::rating($midterm, $final)]);
        }
    }
}
