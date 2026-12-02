<?php

namespace App\Http\Controllers;

use App\Models\Student;
use App\Models\Term;
use App\Services\Assessment;
use App\Support\AuditLogger;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

/**
 * A student's fees: the student's My Fees page, and the Statement of Account PDF for the student or the registrar.
 */
class StatementController extends Controller
{
    /** My Fees (student portal). */
    public function page(Request $request)
    {
        $student = $this->own($request);
        $terms = Assessment::termsFor($student);
        $term = $terms->firstWhere('id', $request->integer('term')) ?? $terms->first();

        return view('student.fees', [
            'student' => $student,
            'terms' => $terms,
            'account' => $term ? Assessment::for($student, $term) : null,
        ]);
    }

    public function mine(Request $request)
    {
        return $this->pdf($request, $this->own($request));
    }

    /** Registrar / administrator: any student's statement. */
    public function staff(Request $request, Student $student)
    {
        return $this->pdf($request, $student);
    }

    private function own(Request $request): Student
    {
        return $request->attributes->get('student') ?? Student::where('user_id', $request->user()->id)->firstOrFail();
    }

    private function pdf(Request $request, Student $student)
    {
        $request->validate(['term' => ['required', 'integer', 'exists:terms,id']]);
        $term = Term::with('academicYear')->findOrFail($request->integer('term'));
        $student->loadMissing('program');

        AuditLogger::log('student.statement', $student, "Statement of account of {$student->full_name} ({$student->student_number}) for {$term->name} · {$term->academicYear->name} printed by {$request->user()->name}");

        return Pdf::loadView('fees.statement-pdf', [
            'student' => $student,
            'account' => Assessment::for($student, $term),
            'copy' => $request->user()->role === 'student' ? 'Student copy' : 'Registrar copy',
            'generatedAt' => now(),
            'generatedBy' => $request->user()->name,
        ])->setPaper('a4')->download('statement-of-account-' . $student->student_number . '-' . str($term->academicYear->name . ' ' . $term->name)->slug() . '.pdf');
    }
}
