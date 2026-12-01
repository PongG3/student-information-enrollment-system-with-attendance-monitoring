<?php

namespace Database\Seeders;

use App\Models\Program;
use App\Models\Subject;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * The BS Computer Science curriculum, from the school's curriculum sheet: every subject with its credit units and
 * contact hours (lecture / laboratory), the year and semester it is taken, and its prerequisites.
 *
 * Safe to run again. A subject that already exists under the same code (spaces ignored, so "DCIT25" is "DCIT 25")
 * is updated to the sheet; nothing else is removed. Run with: php artisan db:seed --class=BscsCurriculumSeeder
 */
class BscsCurriculumSeeder extends Seeder
{
    /** Codes starting with these are general education / PE / NSTP: minor subjects, open to every program. */
    private const GENERAL = ['GNED', 'FITT', 'NSTP', 'CVSU'];

    /**
     * [year, semester (3 = mid-year), code, title, lec units, lab units, lec hours, lab hours, prerequisites, options]
     * options: 'non_credit' => true, 'standing' => year standing needed.
     */
    private const SUBJECTS = [
        // First year, first semester
        [1, 1, 'GNED 02', 'Ethics', 3, 0, 3, 0, []],
        [1, 1, 'GNED 05', 'Purposive Communication', 3, 0, 3, 0, []],
        [1, 1, 'GNED 11', 'Kontekstwalisadong Komunikasyon sa Filipino', 3, 0, 3, 0, []],
        [1, 1, 'COSC 50', 'Discrete Structures I', 3, 0, 3, 0, []],
        [1, 1, 'DCIT 21', 'Introduction to Computing', 2, 1, 2, 3, []],
        [1, 1, 'DCIT 22', 'Computer Programming I', 1, 2, 1, 6, []],
        [1, 1, 'FITT 1', 'Movement Enhancement', 2, 0, 2, 0, []],
        [1, 1, 'NSTP 1', 'National Service Training Program 1', 3, 0, 3, 0, []],
        [1, 1, 'CVSU 101', 'Institutional Orientation', 1, 0, 1, 0, [], ['non_credit' => true]],
        // First year, second semester
        [1, 2, 'GNED 01', 'Art Appreciation', 3, 0, 3, 0, []],
        [1, 2, 'GNED 03', 'Mathematics in the Modern World', 3, 0, 3, 0, []],
        [1, 2, 'GNED 06', 'Science, Technology and Society', 3, 0, 3, 0, []],
        [1, 2, 'GNED 12', 'Dalumat Ng/Sa Filipino', 3, 0, 3, 0, ['GNED 11']],
        [1, 2, 'DCIT 23', 'Computer Programming II', 1, 2, 1, 6, ['DCIT 22']],
        [1, 2, 'ITEC 50', 'Web Systems and Technologies', 2, 1, 2, 3, ['DCIT 21']],
        [1, 2, 'FITT 2', 'Fitness Exercises', 2, 0, 2, 0, ['FITT 1']],
        [1, 2, 'NSTP 2', 'National Service Training Program 2', 3, 0, 3, 0, ['NSTP 1']],
        // Second year, first semester
        [2, 1, 'GNED 04', 'Mga Babasahin Hinggil sa Kasaysayan ng Pilipinas', 3, 0, 3, 0, []],
        [2, 1, 'MATH 1', 'Analytic Geometry', 3, 0, 3, 0, ['GNED 03']],
        [2, 1, 'COSC 55', 'Discrete Structures II', 3, 0, 3, 0, ['COSC 50']],
        [2, 1, 'COSC 60', 'Digital Logic Design', 2, 1, 2, 3, ['COSC 50', 'DCIT 23']],
        [2, 1, 'DCIT 50', 'Object Oriented Programming', 2, 1, 2, 3, ['DCIT 23']],
        [2, 1, 'DCIT 24', 'Information Management', 2, 1, 2, 3, ['DCIT 23']],
        [2, 1, 'INSY 50', 'Fundamentals of Information Systems', 3, 0, 3, 0, ['DCIT 21']],
        [2, 1, 'FITT 3', 'Physical Activities towards Health and Fitness 1', 2, 0, 2, 0, ['FITT 1']],
        // Second year, second semester
        [2, 2, 'GNED 08', 'Understanding the Self', 3, 0, 3, 0, []],
        [2, 2, 'GNED 14', 'Panitikang Panlipunan', 3, 0, 3, 0, []],
        [2, 2, 'MATH 2', 'Calculus', 3, 0, 3, 0, ['MATH 1']],
        [2, 2, 'COSC 65', 'Architecture and Organization', 2, 1, 2, 3, ['COSC 60']],
        [2, 2, 'COSC 70', 'Software Engineering I', 3, 0, 3, 0, ['DCIT 50', 'DCIT 24']],
        [2, 2, 'DCIT 25', 'Data Structures and Algorithms', 2, 1, 2, 3, ['DCIT 23']],
        [2, 2, 'DCIT 55', 'Advanced Database Management System', 2, 1, 2, 3, ['DCIT 24']],
        [2, 2, 'FITT 4', 'Physical Activities towards Health and Fitness 2', 2, 0, 2, 0, ['FITT 1']],
        // Third year, first semester
        [3, 1, 'MATH 3', 'Linear Algebra', 3, 0, 3, 0, ['MATH 2']],
        [3, 1, 'COSC 75', 'Software Engineering II', 2, 1, 2, 3, ['COSC 70']],
        [3, 1, 'COSC 80', 'Operating Systems', 2, 1, 2, 3, ['DCIT 25']],
        [3, 1, 'COSC 85', 'Networks and Communication', 2, 1, 2, 3, ['ITEC 50']],
        [3, 1, 'COSC 101', 'CS Elective 1 (Computer Graphics and Visual Computing)', 2, 1, 2, 3, ['DCIT 23']],
        [3, 1, 'DCIT 26', "Applications Dev't and Emerging Technologies", 2, 1, 2, 3, ['ITEC 50']],
        [3, 1, 'DCIT 65', 'Social and Professional Issues', 3, 0, 3, 0, []],
        // Third year, second semester
        [3, 2, 'GNED 09', 'Life and Works of Rizal', 3, 0, 3, 0, ['GNED 04']],
        [3, 2, 'MATH 4', 'Experimental Statistics', 2, 1, 2, 3, ['MATH 2']],
        [3, 2, 'COSC 90', 'Design and Analysis of Algorithm', 3, 0, 3, 0, ['DCIT 25']],
        [3, 2, 'COSC 95', 'Programming Languages', 3, 0, 3, 0, ['DCIT 25']],
        [3, 2, 'COSC 106', 'CS Elective 2 (Introduction to Game Development)', 2, 1, 2, 3, ['MATH 3', 'COSC 101']],
        [3, 2, 'DCIT 60', 'Methods of Research', 3, 0, 3, 0, [], ['standing' => 3]],
        [3, 2, 'ITEC 85', 'Information Assurance and Security', 3, 0, 3, 0, ['DCIT 24']],
        // Third year, mid-year (incoming 4th year)
        [3, 3, 'COSC 199', 'Practicum (minimum of 200 hrs.)', 3, 0, 0, 0, [], ['standing' => 3]],
        // Fourth year, first semester
        [4, 1, 'ITEC 80', 'Human Computer Interaction', 3, 0, 3, 0, ['ITEC 85']],
        [4, 1, 'COSC 100', 'Automata Theory and Formal Languages', 3, 0, 3, 0, ['COSC 90']],
        [4, 1, 'COSC 105', 'Intelligent Systems', 2, 1, 2, 3, ['MATH 4', 'COSC 55', 'DCIT 50']],
        [4, 1, 'COSC 111', 'CS Elective 3 (Internet of Things)', 2, 1, 2, 3, ['COSC 60']],
        [4, 1, 'COSC 200A', 'Undergraduate Thesis I', 3, 0, 3, 0, [], ['standing' => 4]],
        // Fourth year, second semester
        [4, 2, 'GNED 07', 'The Contemporary World', 3, 0, 3, 0, []],
        [4, 2, 'GNED 10', 'Gender and Society', 3, 0, 3, 0, []],
        [4, 2, 'COSC 110', 'Numerical and Symbolic Computation', 2, 1, 2, 3, ['COSC 60']],
        [4, 2, 'COSC 200B', 'Undergraduate Thesis II', 3, 0, 3, 0, ['COSC 200A']],
    ];

    public function run(): void
    {
        $program = Program::firstOrCreate(['code' => 'BSCS'], ['name' => 'BS Computer Science']);

        DB::transaction(function () use ($program) {
            $ids = [];
            $order = [];

            foreach (self::SUBJECTS as $row) {
                [$year, $semester, $code, $title, $lecU, $labU, $lecH, $labH] = $row;
                $options = $row[9] ?? [];
                $general = in_array(strtok($code, ' '), self::GENERAL, true);

                // The same code written without spaces (DCIT25) is the same subject.
                $subject = Subject::whereRaw("REPLACE(UPPER(code), ' ', '') = ?", [str_replace(' ', '', $code)])->first() ?? new Subject();
                $subject->fill([
                    'code' => $code, 'title' => $title,
                    'lec_units' => $lecU, 'lab_units' => $labU, 'units' => $lecU + $labU,
                    'lec_hours' => $lecH, 'lab_hours' => $labH,
                    'is_credit' => ! ($options['non_credit'] ?? false),
                    'standing_year' => $options['standing'] ?? null,
                    'category' => $general ? Subject::MINOR : Subject::MAJOR,
                    'year_level' => $general ? null : $subject->year_level,
                ]);
                $subject->is_active ??= true;
                $subject->save();
                $ids[$code] = $subject->id;

                // Place it in the BSCS curriculum (other programs it belongs to are kept).
                $order["{$year}-{$semester}"] = ($order["{$year}-{$semester}"] ?? 0) + 1;
                $program->subjects()->syncWithoutDetaching([$subject->id => [
                    'year_level' => $year, 'semester' => $semester, 'sort_order' => $order["{$year}-{$semester}"],
                ]]);
            }

            foreach (self::SUBJECTS as $row) {
                Subject::find($ids[$row[2]])->prerequisites()->sync(array_map(fn ($code) => $ids[$code], $row[8]));
            }
        });
    }
}
