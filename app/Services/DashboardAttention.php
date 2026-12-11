<?php

namespace App\Services;

use App\Models\AbsenceExcuse;
use App\Models\Term;
use App\Models\User;

/** The "Needs attention" list on the dashboards: only things that actually need someone to act. */
class DashboardAttention
{
    /** Excuse letters named one by one in a teacher's notifications; any more are summed up in one line. */
    public const LETTERS_LISTED = 5;

    /**
     * @param  array  $today     DashboardStats::today() result
     * @param  array|null  $overview  DashboardStats::overview() result (admin and registrar only)
     * @return array<int, array{count: int, label: string, url: string, tone: string}>
     */
    public static function items(User $user, ?Term $term, array $today, ?array $overview): array
    {
        $items = [];
        $isTeacher = $user->role === 'teacher';

        if (! $term && $user->role === 'admin') {
            $items[] = ['count' => 1, 'label' => 'No current term has been set. Please choose one so that classes and attendance work.', 'url' => route('academic-years.index'), 'tone' => 'danger'];
        }

        if ($overview && $overview['pending'] > 0) {
            $items[] = [
                'count' => $overview['pending'],
                'label' => trans_choice('{1} Enrollment awaiting review.|[2,*] Enrollments awaiting review.', $overview['pending']),
                'url' => route('enrollments.index', array_filter(['status' => 'pending', 'term' => $term?->id])),
                'tone' => 'warning',
            ];
        }

        $missing = max(0, $today['expected'] - $today['recorded']);
        if ($missing > 0) {
            $items[] = [
                'count' => $missing,
                'label' => $isTeacher
                    ? trans_choice('{1} Class without an attendance sheet today.|[2,*] Classes without an attendance sheet today.', $missing)
                    : trans_choice('{1} Class attendance sheet not yet recorded today.|[2,*] Class attendance sheets not yet recorded today.', $missing),
                'url' => route('attendance.index'),
                'tone' => 'warning',
            ];
        }

        // Past meetings (last two weeks) that never got a sheet: without this a skipped week goes unnoticed
        // and the attendance percentages look better than they are.
        if ($term) {
            $past = MissingSheets::recentCount($term->id, $isTeacher ? $user->id : null);
            if ($past > 0) {
                $items[] = [
                    'count' => $past,
                    'label' => trans_choice('{1} Past class meeting without an attendance sheet (last two weeks).|[2,*] Past class meetings without an attendance sheet (last two weeks).', $past),
                    'url' => route('reports.show', ['missing-sheets', 'from' => today()->subDays(14)->toDateString()]),
                    'tone' => 'danger',
                ];
            }
        }

        // Excuse letters waiting for the teacher's decision (made on that day's sheet): one line per student and
        // class, newest first, naming who sent it, so the teacher sees at once that a student sent a letter.
        // A letter covering several days of the same class is one line. Beyond a few, the rest are summed up.
        if ($term && $isTeacher) {
            $letters = AbsenceExcuse::with(['student:id,first_name,last_name', 'classOffering.subject:id,code'])
                ->where('status', AbsenceExcuse::STATUS_PENDING)
                ->whereHas('classOffering', fn ($q) => $q->where('term_id', $term->id)->where('teacher_id', $user->id))
                ->orderBy('date')->get()
                ->groupBy(fn ($letter) => $letter->student_id . '|' . $letter->class_offering_id)
                ->sortByDesc(fn ($group) => $group->max('created_at'))
                ->values();

            foreach ($letters->take(self::LETTERS_LISTED) as $group) {
                $first = $group->first();
                $meetings = $group->count();
                $when = $meetings === 1 ? $first->date->format('M j') : "{$meetings} meetings from " . $first->date->format('M j');
                $items[] = [
                    'count' => $meetings,
                    'label' => "{$first->student->first_name} {$first->student->last_name} submitted an excuse letter for {$first->classOffering->subject->code} ({$when}).",
                    'url' => route('attendance.sheet', ['class_offering' => $first->class_offering_id, 'date' => $first->date->toDateString()]),
                    'tone' => 'info',
                ];
            }

            $rest = $letters->slice(self::LETTERS_LISTED);
            if ($rest->isNotEmpty()) {
                $count = $rest->sum(fn ($group) => $group->count());
                $oldest = $rest->flatten()->sortBy('date')->first();
                $items[] = [
                    'count' => $count,
                    'label' => trans_choice('{1} Additional excuse letter awaiting your decision.|[2,*] Additional excuse letters awaiting your decision.', $count),
                    'url' => route('attendance.sheet', ['class_offering' => $oldest->class_offering_id, 'date' => $oldest->date->toDateString()]),
                    'tone' => 'info',
                ];
            }
        }

        // Teachers' reports of students dropping a class, waiting for the registrar (or an administrator).
        if (in_array($user->role, ['admin', 'registrar'], true)) {
            $drops = MenuBadges::for($user)['pending_drop_reports'];
            if ($drops > 0) {
                $items[] = [
                    'count' => $drops,
                    'label' => trans_choice('{1} Drop report from a teacher awaiting action.|[2,*] Drop reports from teachers awaiting action.', $drops),
                    'url' => route('drop-reports.index'),
                    'tone' => 'warning',
                ];
            }
        }

        // Grade sheets teachers submitted, waiting for approval.
        if (in_array($user->role, ['admin', 'registrar'], true)) {
            $sheets = MenuBadges::for($user)['submitted_grade_sheets'];
            if ($sheets > 0) {
                $items[] = [
                    'count' => $sheets,
                    'label' => trans_choice('{1} Grade sheet awaiting approval.|[2,*] Grade sheets awaiting approval.', $sheets),
                    'url' => route('grades.index', ['status' => 'submitted']),
                    'tone' => 'warning',
                ];
            }
        }

        // Approved grades with a student enrolled afterwards, who has no grade: the registrar reopens the sheet.
        if (in_array($user->role, ['admin', 'registrar'], true)) {
            $missing = \App\Models\GradeSheet::withStudentsMissingGrades()->with('classOffering.subject')->get();
            if ($missing->isNotEmpty()) {
                $items[] = [
                    'count' => $missing->count(),
                    'label' => $missing->count() === 1
                        ? "A student in {$missing->first()->classOffering->subject->code} has no grade (enrolled after the grades were approved)."
                        : "Classes with students who have no grade (enrolled after the grades were approved).",
                    'url' => $missing->count() === 1 ? route('grades.show', $missing->first()->class_offering_id) : route('grades.index', ['status' => 'approved']),
                    'tone' => 'warning',
                ];
            }
        }

        // Grade submission deadline: a teacher's classes due within a week or late; for the registrar, late classes.
        if ($isTeacher || in_array($user->role, ['admin', 'registrar'], true)) {
            $pending = GradeDeadline::pending($isTeacher ? $user->id : null);
            $late = $pending->filter(fn ($class) => GradeDeadline::isLate($class));
            $soon = $pending->reject(fn ($class) => GradeDeadline::isLate($class));

            if ($late->isNotEmpty()) {
                $due = GradeDeadline::day($late->min(fn ($c) => $c->term->grades_due_on));
                $items[] = [
                    'count' => $late->count(),
                    'label' => $isTeacher
                        ? trans_choice("{1}Your grades for :subject are late (due {$due}).|[2,*]Your grades for :count classes are late (due {$due}).", $late->count(), ['subject' => $late->first()->subject->code])
                        : trans_choice("{1}Class with grades not yet submitted (due {$due}).|[2,*]Classes with grades not yet submitted (due {$due}).", $late->count()),
                    'url' => route('grades.index', ['status' => 'late']),
                    'tone' => 'danger',
                ];
            }
            if ($isTeacher && $soon->isNotEmpty()) {
                $due = GradeDeadline::day($soon->min(fn ($c) => $c->term->grades_due_on));
                $items[] = [
                    'count' => $soon->count(),
                    'label' => trans_choice("{1}Grades for :subject are due on {$due}.|[2,*]Grades for :count classes are due on {$due}.", $soon->count(), ['subject' => $soon->first()->subject->code]),
                    'url' => route('grades.index'),
                    'tone' => 'warning',
                ];
            }
        }

        // A teacher's grade sheets the registrar returned, to correct and submit again.
        if ($isTeacher) {
            $returned = \App\Models\GradeSheet::where('status', \App\Models\GradeSheet::RETURNED)
                ->whereHas('classOffering', fn ($q) => $q->where('teacher_id', $user->id))->with('classOffering.subject')->get();
            if ($returned->isNotEmpty()) {
                $items[] = [
                    'count' => $returned->count(),
                    'label' => $returned->count() === 1
                        ? "The registrar returned your grades for {$returned->first()->classOffering->subject->code}."
                        : "The registrar returned {$returned->count()} of your grade sheets.",
                    'url' => $returned->count() === 1 ? route('grades.show', $returned->first()->class_offering_id) : route('grades.index', ['status' => 'returned']),
                    'tone' => 'danger',
                ];
            }
        }

        // Photos students submitted, waiting for the registrar (or an administrator) to approve them.
        if (in_array($user->role, ['admin', 'registrar'], true)) {
            $photos = \App\Models\Student::whereNotNull('pending_photo_path')->orderBy('pending_photo_at')->get(['id']);
            if ($photos->isNotEmpty()) {
                $items[] = [
                    'count' => $photos->count(),
                    'label' => trans_choice('{1} Student photo awaiting approval.|[2,*] Student photos awaiting approval.', $photos->count()),
                    'url' => route('students.show', $photos->first()->id),
                    'tone' => 'info',
                ];
            }
        }

        // Documents students uploaded, waiting to be checked and verified.
        if (in_array($user->role, ['admin', 'registrar'], true)) {
            $uploads = \App\Models\StudentRequirement::where('status', 'submitted')->whereNotNull('file_path')->orderBy('submitted_at')->get(['student_id']);
            if ($uploads->isNotEmpty()) {
                $items[] = [
                    'count' => $uploads->count(),
                    'label' => trans_choice('{1} Uploaded document awaiting verification.|[2,*] Uploaded documents awaiting verification.', $uploads->count()),
                    'url' => route('students.show', $uploads->first()->student_id) . '#pane-requirements',
                    'tone' => 'info',
                ];
            }
        }

        // The staff data privacy policy is still a draft: nobody has been asked to agree yet.
        if ($user->role === 'admin' && ! \App\Support\PrivacyPolicy::published()) {
            $items[] = [
                'count' => 1,
                'label' => 'The data privacy policy has not been published. Please review and publish it so that staff can agree to it.',
                'url' => route('privacy-policy.edit'),
                'tone' => 'info',
            ];
        }

        // The administrator sees only work waiting on them (setup, requests, missing sheets, temporary passwords);
        // absence alerts stay on the registrar's and teachers' dashboards and in the Absentees report.
        if ($term && $user->role !== 'admin') {
            $flagged = AttendanceStats::flagged($term, $isTeacher ? $user->id : null, null, 500)->count();
            if ($flagged > 0) {
                $items[] = [
                    'count' => $flagged,
                    'label' => trans_choice('{1} Attendance record over the absence limit.|[2,*] Attendance records over the absence limit.', $flagged),
                    'url' => $isTeacher ? route('attendance.index') : route('reports.index'),
                    'tone' => 'danger',
                ];
            }
        }

        // Only the administrator can follow this up, and no other page shows it.
        if ($user->role === 'admin') {
            $mustChange = User::where('is_active', true)->where('must_change_password', true)->count();
            if ($mustChange > 0) {
                $items[] = [
                    'count' => $mustChange,
                    'label' => trans_choice('{1} Account has not yet changed its temporary password.|[2,*] Accounts have not yet changed their temporary passwords.', $mustChange),
                    'url' => route('users.index'),
                    'tone' => 'info',
                ];
            }
        }

        return $items;
    }
}
