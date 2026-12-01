<?php

namespace Database\Seeders;

use App\Http\Controllers\CurriculumController;
use App\Models\Program;
use App\Models\Subject;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Loads one program's curriculum from its curriculum sheet. Each subject's place (year, semester, order), units,
 * contact hours, year standing, prerequisites and course group are stored on that program's curriculum entry, so
 * two programs can take the same subject differently. Safe to run again.
 *
 * A subject is matched by its code with spaces ignored ("DCIT25" is "DCIT 25"). New subjects are created from the
 * sheet. Existing subjects keep their own details unless the seeder owns them ($updatesSubjects).
 */
abstract class CurriculumSheetSeeder extends Seeder
{
    /** Codes starting with these are general education / PE / NSTP / orientation: minor subjects, open to all. */
    protected const GENERAL = ['GNED', 'FITT', 'NSTP', 'CVSU'];

    /** [program code, program name] */
    abstract protected function program(): array;

    /**
     * [year, semester (3 = mid-year), code, title, lec units, lab units, lec hours, lab hours, prerequisites, options]
     * options: 'non_credit' => true, 'standing' => year, 'group' => key of Subject::COURSE_GROUPS.
     */
    abstract protected function subjects(): array;

    /** Codes in the "Common Courses" group (the rest are guessed from the code and title). */
    protected function commonCourses(): array
    {
        return ['DCIT 21', 'DCIT 22', 'DCIT 23', 'DCIT 24', 'DCIT 25', 'DCIT 26'];
    }

    /** Whether this sheet sets the subjects' own details (title, units...) or only its curriculum entries. */
    protected bool $updatesSubjects = false;

    public function run(): void
    {
        [$code, $name] = $this->program();
        $program = Program::firstOrCreate(['code' => $code], ['name' => $name]);

        DB::transaction(function () use ($program) {
            $ids = [];
            $order = [];

            foreach ($this->subjects() as $row) {
                [$year, $semester, $code, $title, $lecU, $labU, $lecH, $labH] = $row;
                $options = $row[9] ?? [];
                $general = in_array(strtok($code, ' '), self::GENERAL, true);

                // The same code written without spaces (DCIT25) is the same subject.
                $subject = Subject::whereRaw("REPLACE(UPPER(code), ' ', '') = ?", [str_replace(' ', '', $code)])->first();
                if (! $subject || $this->updatesSubjects) {
                    $subject ??= new Subject(['is_active' => true]);
                    $subject->fill([
                        'code' => $code, 'title' => $title,
                        'lec_units' => $lecU, 'lab_units' => $labU, 'units' => $lecU + $labU,
                        'lec_hours' => $lecH, 'lab_hours' => $labH,
                        'is_credit' => ! ($options['non_credit'] ?? false),
                        'standing_year' => $options['standing'] ?? null,
                        'category' => $general ? Subject::MINOR : Subject::MAJOR,
                        'year_level' => $general ? null : $subject->year_level,
                    ])->save();
                }
                $ids[$code] = $subject->id;

                $order["{$year}-{$semester}"] = ($order["{$year}-{$semester}"] ?? 0) + 1;
                $group = $options['group'] ?? (in_array($code, $this->commonCourses(), true) ? 'common' : $subject->guessCourseGroup());
                $program->subjects()->syncWithoutDetaching([$subject->id => [
                    'year_level' => $year, 'semester' => $semester, 'sort_order' => $order["{$year}-{$semester}"],
                    'lec_units' => $lecU, 'lab_units' => $labU, 'lec_hours' => $lecH, 'lab_hours' => $labH,
                    'standing_year' => $options['standing'] ?? null, 'own_prerequisites' => true, 'course_group' => $group,
                ]]);
            }

            foreach ($this->subjects() as $row) {
                $subject = Subject::find($ids[$row[2]]);
                $prerequisites = array_map(fn ($code) => $ids[$code] ?? Subject::whereRaw("REPLACE(UPPER(code), ' ', '') = ?", [str_replace(' ', '', $code)])->value('id'), $row[8]);
                CurriculumController::setPrerequisites($program, $subject, array_filter($prerequisites));
                if ($this->updatesSubjects) {
                    $subject->prerequisites()->sync(array_filter($prerequisites));   // also the subject's own (its default)
                }
            }
        });
    }
}
