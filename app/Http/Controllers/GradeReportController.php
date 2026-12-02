<?php

namespace App\Http\Controllers;

use App\Models\Student;
use App\Models\Term;
use App\Services\StudentGrades;
use App\Support\AuditLogger;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

/**
 * A student's official grades: the student's My Grades page, and the Report of Grades PDF (one term, or every
 * term) for the student or the registrar. Only grades the registrar approved appear.
 */
class GradeReportController extends Controller
{
    /** My Grades (student portal). */
    public function page(Request $request)
    {
        $student = $this->own($request);
        $request->validate(['term' => ['nullable', 'integer']]);

        $all = StudentGrades::terms($student);
        $termId = $request->integer('term') ?: null;
        $terms = $termId ? $all->filter(fn ($t) => (int) $t['term']->id === $termId)->values() : $all;
        $overall = StudentGrades::totals($all->flatMap(fn ($t) => $t['rows']));

        // Seen: the "new grade" notification goes away.
        if ($all->isNotEmpty()) {
            $student->forceFill(['grades_seen_at' => now()])->saveQuietly();
            \App\Support\Navigation::refreshNotifications();
        }

        return view('student.grades', ['student' => $student, 'all' => $all, 'terms' => $terms, 'termId' => $termId, 'overall' => $overall]);
    }

    public function mine(Request $request)
    {
        return $this->pdf($request, $this->own($request), route('student.grades'));
    }

    /** Registrar / administrator: any student's report. */
    public function staff(Request $request, Student $student)
    {
        return $this->pdf($request, $student, route('students.show', ['student' => $student, 'tab' => 'enrollments']));
    }

    private function own(Request $request): Student
    {
        return $request->attributes->get('student') ?? Student::where('user_id', $request->user()->id)->firstOrFail();
    }

    private function pdf(Request $request, Student $student, string $back)
    {
        $request->validate(['term' => ['nullable', 'integer']]);
        $term = $request->integer('term') ? Term::with('academicYear')->find($request->integer('term')) : null;

        $terms = StudentGrades::terms($student, $term?->id);
        if ($terms->isEmpty()) {
            return redirect($back)->with('error', $term
                ? "No approved grades in {$term->name} · {$term->academicYear->name} yet."
                : 'No approved grades yet, so there is no report of grades.');
        }

        $student->loadMissing('program');
        $data = [
            'student' => $student,
            'terms' => $terms,
            'term' => $term,
            'overall' => StudentGrades::totals($terms->flatMap(fn ($t) => $t['rows'])),
            'copy' => $request->user()->role === 'student' ? 'Student copy' : 'Registrar copy',
            'generatedAt' => now(),
            'generatedBy' => $request->user()->name,
        ];

        $scope = $term ? "{$term->name} · {$term->academicYear->name}" : 'all terms';
        AuditLogger::log('student.grade_report', $student, "Report of grades of {$student->full_name} ({$student->student_number}) for {$scope} printed by {$request->user()->name}");

        return Pdf::loadView('grades.report-pdf', $data)->setPaper('a4')
            ->download('report-of-grades-' . $student->student_number . '-' . str($term ? $term->academicYear->name . ' ' . $term->name : 'all-terms')->slug() . '.pdf');
    }
}
