<?php

namespace App\Http\Controllers;

use App\Models\Student;
use App\Services\CurriculumChecklist;
use App\Services\StudentGrades;
use App\Support\AuditLogger;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

/**
 * The curriculum checklist: a student's progress through their program's curriculum, for the registrar when
 * advising and for the student. Also as a PDF.
 */
class CurriculumChecklistController extends Controller
{
    /** Registrar / administrator: any student's checklist. */
    public function staff(Student $student)
    {
        return $this->page($student, true);
    }

    /** A student: their own. */
    public function mine(Request $request)
    {
        return $this->page($this->own($request), false);
    }

    public function staffPdf(Request $request, Student $student)
    {
        return $this->pdf($request, $student);
    }

    public function minePdf(Request $request)
    {
        return $this->pdf($request, $this->own($request));
    }

    private function own(Request $request): Student
    {
        return $request->attributes->get('student') ?? Student::where('user_id', $request->user()->id)->firstOrFail();
    }

    private function page(Student $student, bool $isStaff)
    {
        return view('checklist.show', CurriculumChecklist::for($student) + [
            'student' => $student,
            'isStaff' => $isStaff,
            'gwa' => StudentGrades::totals(StudentGrades::terms($student)->flatMap(fn ($t) => $t['rows']))['gwa'],
        ]);
    }

    private function pdf(Request $request, Student $student)
    {
        $data = CurriculumChecklist::for($student);
        if (! $data['program'] || $data['years']->isEmpty()) {
            return back()->with('error', 'The student\'s program has no curriculum yet, so there is no checklist.');
        }

        AuditLogger::log('student.checklist', $student, "Curriculum checklist of {$student->full_name} ({$student->student_number}) printed by {$request->user()->name}");

        return Pdf::loadView('checklist.pdf', $data + [
            'student' => $student,
            'gwa' => StudentGrades::totals(StudentGrades::terms($student)->flatMap(fn ($t) => $t['rows']))['gwa'],
            'copy' => $request->user()->role === 'student' ? 'Student copy' : 'Registrar copy',
            'generatedAt' => now(),
            'generatedBy' => $request->user()->name,
        ])->setPaper('a4')->download('curriculum-checklist-' . $student->student_number . '.pdf');
    }
}
