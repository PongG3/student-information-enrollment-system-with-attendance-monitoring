<?php

use App\Http\Controllers\AccountPasswordController;
use App\Http\Controllers\AcademicYearController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\ClassOfferingController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EnrollmentController;
use App\Http\Controllers\ProgramController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\StudentAccountController;
use App\Http\Controllers\PersonalDataController;
use App\Http\Controllers\PrivacyPolicyController;
use App\Http\Controllers\StaffProfileController;
use App\Http\Controllers\StudentController;
use App\Http\Controllers\StudentImportController;
use App\Http\Controllers\StudentRequirementController;
use App\Http\Controllers\SubjectController;
use App\Http\Controllers\TermController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('login'));

// The school logo from System Settings (public: shown on the sign-in page).
Route::get('/school-logo', [SettingController::class, 'logo'])->name('school.logo');

// Privacy notice (Data Privacy Act, RA 10173): public, linked from the sign-in page and the student forms.
Route::view('/privacy', 'privacy')->name('privacy');

// /dashboard sends each logged-in user to their own role's dashboard.
Route::get('/dashboard', function () {
    $route = auth()->user()->role . '.dashboard';

    // A role without a dashboard cannot continue.
    if (! Route::has($route)) {
        Auth::logout();
        request()->session()->invalidate();
        request()->session()->regenerateToken();

        return redirect()->route('login')
            ->withErrors(['email' => 'Your account has no workspace. Please contact the registrar.']);
    }

    return redirect()->route($route);
})->middleware('auth')->name('dashboard');

// One dashboard per staff role.
foreach (['admin', 'registrar', 'teacher'] as $role) {
    Route::get("/{$role}/dashboard", DashboardController::class)
        ->middleware(['auth', "role:{$role}"])
        ->name("{$role}.dashboard");
}

// The top-bar search: staff only (teachers see only their own classes).
Route::get('/search', SearchController::class)
    ->middleware(['auth', 'role:admin,registrar,teacher'])
    ->name('search');

// Every role can change its own password.
Route::middleware(['auth', 'role:admin,registrar,teacher,student'])->group(function () {
    Route::get('/account/password', [AccountPasswordController::class, 'edit'])->name('account.password');
    Route::put('/account/password', [AccountPasswordController::class, 'update'])->name('account.password.update');

    // Calendar of Activities: everyone sees it; the administrator and the registrar keep it up to date.
    Route::get('calendar', [\App\Http\Controllers\CalendarController::class, 'index'])->name('calendar.index');
});
Route::middleware(['auth', 'role:admin,registrar'])->group(function () {
    Route::post('calendar', [\App\Http\Controllers\CalendarController::class, 'store'])->name('calendar.store');
    Route::put('calendar/{activity}', [\App\Http\Controllers\CalendarController::class, 'update'])->whereNumber('activity')->name('calendar.update');
    Route::delete('calendar/{activity}', [\App\Http\Controllers\CalendarController::class, 'destroy'])->whereNumber('activity')->name('calendar.destroy');
});

// Administrator and Registrar.
Route::middleware(['auth', 'role:admin,registrar'])->group(function () {
    Route::resource('subjects', SubjectController::class)->only(['index', 'store', 'update']);

    // Start a term from an earlier one: copy its classes.
    Route::post('classes/copy', [\App\Http\Controllers\ClassCopyController::class, 'store'])->name('classes.copy');

    Route::resource('classes', ClassOfferingController::class)
        ->parameters(['classes' => 'class_offering'])
        ->except(['show', 'destroy']);

    // Student records (archived students are still reachable so they can be viewed and restored).
    Route::get('students', [StudentController::class, 'index'])->name('students.index');
    Route::get('students/export', [StudentController::class, 'export'])->name('students.export');
    Route::get('students/create', [StudentController::class, 'create'])->name('students.create');
    // Import from CSV: upload -> preview (every row checked) -> confirm.
    // End of the academic year: move students up one year level (preview, then confirm).
    Route::get('students/promote', [\App\Http\Controllers\StudentPromotionController::class, 'create'])->name('students.promote');
    Route::post('students/promote', [\App\Http\Controllers\StudentPromotionController::class, 'store'])->name('students.promote.store');
    Route::get('students/import', [StudentImportController::class, 'create'])->name('students.import');
    Route::get('students/import/template', [StudentImportController::class, 'template'])->name('students.import.template');
    Route::post('students/import/preview', [StudentImportController::class, 'preview'])->name('students.import.preview');
    Route::post('students/import', [StudentImportController::class, 'store'])->name('students.import.store');
    Route::post('students/import/cancel', [StudentImportController::class, 'cancel'])->name('students.import.cancel');
    Route::post('students', [StudentController::class, 'store'])->name('students.store');
    Route::get('students/{student}', [StudentController::class, 'show'])->name('students.show')->whereNumber('student')->withTrashed();
    Route::get('students/{student}/edit', [StudentController::class, 'edit'])->name('students.edit')->whereNumber('student');
    Route::put('students/{student}', [StudentController::class, 'update'])->name('students.update')->whereNumber('student');
    Route::delete('students/{student}', [StudentController::class, 'archive'])->name('students.archive')->whereNumber('student');
    Route::post('students/{student}/cancel-open-classes', [StudentController::class, 'cancelOpenClasses'])
        ->name('students.cancel-open-classes')->whereNumber('student');
    Route::post('students/{student}/restore', [StudentController::class, 'restore'])->name('students.restore')->whereNumber('student')->withTrashed();
    Route::get('students/{student}/photo', [StudentController::class, 'photo'])->name('students.photo')->whereNumber('student')->withTrashed();
    // Everything held about one student, as a PDF (Data Privacy Act access request).
    // Certificate of Registration (study load) for one term, as a PDF.
    Route::get('students/{student}/registration-form', [\App\Http\Controllers\RegistrationFormController::class, 'staff'])->name('students.registration-form')->whereNumber('student');
    Route::get('students/{student}/personal-data', [PersonalDataController::class, 'staff'])->name('students.personal-data')->whereNumber('student')->withTrashed();
    // A photo the student submitted: shown to the registrar, then approved (becomes official) or rejected.
    Route::get('students/{student}/photo/pending', [StudentController::class, 'pendingPhoto'])->name('students.photo.pending')->whereNumber('student');
    Route::post('students/{student}/photo/approve', [StudentController::class, 'approvePhoto'])->name('students.photo.approve')->whereNumber('student');
    Route::post('students/{student}/photo/reject', [StudentController::class, 'rejectPhoto'])->name('students.photo.reject')->whereNumber('student');
    Route::post('students/{student}/requirements/{requirement}', [StudentRequirementController::class, 'update'])
        ->name('students.requirements.update')->whereNumber(['student', 'requirement']);
    // Credited subjects (transferees): count as completed for prerequisites.
    Route::post('students/{student}/credits', [\App\Http\Controllers\CreditedSubjectController::class, 'store'])->name('students.credits.store')->whereNumber('student');
    Route::delete('students/{student}/credits/{credit}', [\App\Http\Controllers\CreditedSubjectController::class, 'destroy'])->name('students.credits.destroy')->whereNumber(['student', 'credit']);
    // Send a document back to the student with a reason (they are told on their profile and by email).
    Route::post('students/{student}/requirements/{requirement}/return', [StudentRequirementController::class, 'returnToStudent'])
        ->name('students.requirements.return')->whereNumber(['student', 'requirement']);

    // Sign-in accounts for students (created from the student's own record).
    Route::post('students/{student}/account', [StudentAccountController::class, 'store'])->name('students.account.store')->whereNumber('student');
    Route::post('students/{student}/account/reset', [StudentAccountController::class, 'resetPassword'])->name('students.account.reset')->whereNumber('student');
    Route::post('students/{student}/account/status', [StudentAccountController::class, 'toggleStatus'])->name('students.account.status')->whereNumber('student');

    // Enrollment workflow: pending -> approved -> enrolled (or rejected / cancelled).
    Route::get('enrollments', [EnrollmentController::class, 'index'])->name('enrollments.index');
    Route::get('enrollments/create', [EnrollmentController::class, 'create'])->name('enrollments.create');
    Route::post('enrollments', [EnrollmentController::class, 'store'])->name('enrollments.store');
    Route::post('enrollments/bulk', [EnrollmentController::class, 'bulk'])->middleware('throttle:30,1')->name('enrollments.bulk');
    Route::post('classes/{class_offering}/enroll-section', [EnrollmentController::class, 'enrollSection'])
        ->middleware('throttle:30,1')->whereNumber('class_offering')->name('enrollments.section');
    foreach (['approve', 'reject', 'enroll', 'cancel', 'reopen'] as $action) {
        Route::post("enrollments/{enrollment}/{$action}", [EnrollmentController::class, $action])
            ->name("enrollments.{$action}")->whereNumber('enrollment');
    }
});

// A teacher's own classes.
Route::get('/teacher/classes', [ClassOfferingController::class, 'mine'])
    ->middleware(['auth', 'role:teacher'])
    ->name('teacher.classes');

// Class details: staff see any class, a teacher only their own (checked by ClassOfferingPolicy).
Route::get('classes/{class_offering}', [ClassOfferingController::class, 'show'])
    ->middleware(['auth', 'role:admin,registrar,teacher'])
    ->whereNumber('class_offering')
    ->name('classes.show');

// Printable class list (PDF): staff for any class, a teacher for their own.
Route::get('classes/{class_offering}/class-list', \App\Http\Controllers\ClassRosterController::class)
    ->middleware(['auth', 'role:admin,registrar,teacher', 'throttle:20,1'])
    ->whereNumber('class_offering')
    ->name('classes.roster');

// Attendance: teachers record their own classes, the registrar monitors, the administrator can correct.
Route::middleware(['auth', 'role:admin,registrar,teacher'])->group(function () {
    Route::get('attendance', [AttendanceController::class, 'index'])->name('attendance.index');
    Route::get('attendance/sheet', [AttendanceController::class, 'sheet'])->name('attendance.sheet');
    Route::get('attendance/classes/{class_offering}', [AttendanceController::class, 'summary'])
        ->whereNumber('class_offering')->name('attendance.summary');
});
Route::post('attendance/sheet', [AttendanceController::class, 'save'])
    ->middleware(['auth', 'role:admin,teacher'])->name('attendance.save');
// Curriculum of a program, year by year and semester by semester (administrator and registrar).
Route::middleware(['auth', 'role:admin,registrar'])->group(function () {
    Route::get('programs/{program}/curriculum', [\App\Http\Controllers\CurriculumController::class, 'show'])->name('curriculum.show');
    Route::get('programs/{program}/curriculum/pdf', [\App\Http\Controllers\CurriculumController::class, 'pdf'])->name('curriculum.pdf');
    Route::post('programs/{program}/curriculum', [\App\Http\Controllers\CurriculumController::class, 'store'])->name('curriculum.store');
    Route::put('programs/{program}/curriculum/{subject}', [\App\Http\Controllers\CurriculumController::class, 'update'])->name('curriculum.update');
    Route::delete('programs/{program}/curriculum/{subject}', [\App\Http\Controllers\CurriculumController::class, 'destroy'])->name('curriculum.destroy');
});

// Drop reports: the teacher reports a student who is dropping; the registrar or an administrator decides.
Route::post('classes/{class_offering}/drop-reports', [\App\Http\Controllers\DropReportController::class, 'store'])
    ->middleware(['auth', 'role:admin,teacher'])->whereNumber('class_offering')->name('drop-reports.store');
Route::middleware(['auth', 'role:admin,registrar'])->group(function () {
    Route::get('drop-reports', [\App\Http\Controllers\DropReportController::class, 'index'])->name('drop-reports.index');
    Route::post('drop-reports/confirm', [\App\Http\Controllers\DropReportController::class, 'confirmMany'])->name('drop-reports.confirm-many');
    Route::post('drop-reports/{drop_report}/confirm', [\App\Http\Controllers\DropReportController::class, 'confirm'])->whereNumber('drop_report')->name('drop-reports.confirm');
    Route::post('drop-reports/{drop_report}/decline', [\App\Http\Controllers\DropReportController::class, 'decline'])->whereNumber('drop_report')->name('drop-reports.decline');
});

// Grades: the teacher fills in and submits a class's grade sheet; the registrar (or an administrator) approves it
// or returns it with a note.
Route::middleware(['auth', 'role:admin,registrar,teacher'])->group(function () {
    Route::get('grades', [\App\Http\Controllers\GradeController::class, 'index'])->name('grades.index');
    Route::get('classes/{class_offering}/grades', [\App\Http\Controllers\GradeController::class, 'show'])->whereNumber('class_offering')->name('grades.show');
});
Route::put('classes/{class_offering}/grades', [\App\Http\Controllers\GradeController::class, 'save'])
    ->middleware(['auth', 'role:teacher'])->whereNumber('class_offering')->name('grades.save');
Route::middleware(['auth', 'role:admin,registrar'])->group(function () {
    Route::post('grades/{grade_sheet}/approve', [\App\Http\Controllers\GradeController::class, 'approve'])->whereNumber('grade_sheet')->name('grades.approve');
    Route::post('grades/{grade_sheet}/return', [\App\Http\Controllers\GradeController::class, 'returnToTeacher'])->whereNumber('grade_sheet')->name('grades.return');
    // Curriculum checklist: the student's progress through their program's curriculum (page and PDF).
    Route::get('students/{student}/checklist', [\App\Http\Controllers\CurriculumChecklistController::class, 'staff'])->whereNumber('student')->withTrashed()->name('students.checklist');
    Route::get('students/{student}/checklist/pdf', [\App\Http\Controllers\CurriculumChecklistController::class, 'staffPdf'])->whereNumber('student')->withTrashed()->name('students.checklist.pdf');
    Route::get('students/{student}/grades-report', [\App\Http\Controllers\GradeReportController::class, 'staff'])->whereNumber('student')->withTrashed()->name('students.grades-report');

    // Fees: the fee setup of each term, payments with official receipt numbers, discounts, and the statement of account.
    Route::get('fees', [\App\Http\Controllers\FeeController::class, 'index'])->name('fees.index');
    Route::post('fees', [\App\Http\Controllers\FeeController::class, 'store'])->name('fees.store');
    Route::post('fees/copy', [\App\Http\Controllers\FeeController::class, 'copy'])->name('fees.copy');
    Route::put('fees/{fee}', [\App\Http\Controllers\FeeController::class, 'update'])->whereNumber('fee')->name('fees.update');
    Route::delete('fees/{fee}', [\App\Http\Controllers\FeeController::class, 'destroy'])->whereNumber('fee')->name('fees.destroy');
    Route::put('terms/{term}/payment-due-dates', [\App\Http\Controllers\FeeController::class, 'dueDates'])->whereNumber('term')->name('fees.due-dates');
    Route::get('payments', [\App\Http\Controllers\PaymentController::class, 'index'])->name('payments.index');
    Route::post('payments', [\App\Http\Controllers\PaymentController::class, 'store'])->middleware('throttle:60,1')->name('payments.store');
    Route::post('payments/{payment}/void', [\App\Http\Controllers\PaymentController::class, 'void'])->whereNumber('payment')->name('payments.void');
    Route::post('students/{student}/fee-adjustments', [\App\Http\Controllers\PaymentController::class, 'adjust'])->whereNumber('student')->name('students.fee-adjustments.store');
    Route::delete('fee-adjustments/{adjustment}', [\App\Http\Controllers\PaymentController::class, 'removeAdjustment'])->whereNumber('adjustment')->name('fee-adjustments.destroy');
    Route::get('students/{student}/statement', [\App\Http\Controllers\StatementController::class, 'staff'])->whereNumber('student')->withTrashed()->name('students.statement');
});

// A meeting that did not happen (sudden suspension, teacher absent...): marked, or undone, on its sheet.
Route::post('attendance/no-class', [AttendanceController::class, 'noClass'])
    ->middleware(['auth', 'role:admin,teacher'])->name('attendance.no-class');
Route::delete('attendance/no-class', [AttendanceController::class, 'undoNoClass'])
    ->middleware(['auth', 'role:admin,teacher'])->name('attendance.no-class.undo');

// Archive: staff see what they archived, administrators everything. Students have no access.
Route::middleware(['auth', 'role:admin,registrar,teacher'])->group(function () {
    Route::get('archive', [\App\Http\Controllers\ArchiveController::class, 'index'])->name('archive.index');
    Route::post('archive/{type}/{id}/restore', [\App\Http\Controllers\ArchiveController::class, 'restore'])
        ->whereIn('type', array_keys(\App\Http\Controllers\ArchiveController::TYPES))->whereNumber('id')->name('archive.restore');
    Route::delete('archive/{type}/{id}', [\App\Http\Controllers\ArchiveController::class, 'destroy'])
        ->whereIn('type', array_keys(\App\Http\Controllers\ArchiveController::TYPES))->whereNumber('id')->name('archive.destroy');
});

// Staff data privacy policy: every staff member reads and agrees; the administrator writes and publishes it.
Route::middleware(['auth', 'role:admin,registrar,teacher'])->group(function () {
    Route::get('privacy-policy', [PrivacyPolicyController::class, 'show'])->name('privacy-policy.show');
    Route::post('privacy-policy/agree', [PrivacyPolicyController::class, 'agree'])->name('privacy-policy.agree');

    // My Profile for staff: department, office, contact number and photo.
    Route::get('profile', [StaffProfileController::class, 'show'])->name('profile.show');
    Route::put('profile', [StaffProfileController::class, 'update'])->name('profile.update');
    Route::post('profile/photo', [StaffProfileController::class, 'uploadPhoto'])->middleware('throttle:10,1')->name('profile.photo');
    Route::delete('profile/photo', [StaffProfileController::class, 'removePhoto'])->name('profile.photo.remove');
});

// A staff member's photo: anyone signed in (students see their teachers' photos).
Route::get('staff/{user}/photo', [StaffProfileController::class, 'photo'])
    ->middleware(['auth', 'role:admin,registrar,teacher,student'])->whereNumber('user')->name('staff.photo');

// Administrator only.
Route::middleware(['auth', 'role:admin'])->group(function () {
    Route::get('privacy-policy/edit', [PrivacyPolicyController::class, 'edit'])->name('privacy-policy.edit');
    // Breach register (Data Privacy Act): recorded and updated, never deleted.
    Route::get('data-privacy/breaches', [\App\Http\Controllers\DataBreachController::class, 'index'])->name('breaches.index');
    Route::post('data-privacy/breaches', [\App\Http\Controllers\DataBreachController::class, 'store'])->name('breaches.store');
    Route::put('data-privacy/breaches/{breach}', [\App\Http\Controllers\DataBreachController::class, 'update'])->whereNumber('breach')->name('breaches.update');
    Route::put('privacy-policy', [PrivacyPolicyController::class, 'update'])->name('privacy-policy.update');

    Route::resource('users', UserController::class)->except(['destroy']);
    Route::patch('users/{user}/status', [UserController::class, 'toggleStatus'])->name('users.status');
    Route::post('users/bulk-status', [UserController::class, 'bulkStatus'])->name('users.bulk-status');
    Route::post('users/{user}/reset-password', [UserController::class, 'resetPassword'])->name('users.reset-password');

    Route::resource('programs', ProgramController::class)->only(['index', 'store', 'update', 'destroy']);

    Route::resource('academic-years', AcademicYearController::class)->except(['show', 'destroy']);
    Route::post('academic-years/{academic_year}/current', [AcademicYearController::class, 'makeCurrent'])->name('academic-years.current');
    Route::post('academic-years/{academic_year}/close', [AcademicYearController::class, 'close'])->name('academic-years.close');
    Route::post('academic-years/{academic_year}/reopen', [AcademicYearController::class, 'reopen'])->name('academic-years.reopen');

    Route::resource('terms', TermController::class)->only(['create', 'store', 'edit', 'update']);
    Route::post('terms/{term}/current', [TermController::class, 'makeCurrent'])->name('terms.current');
    Route::post('terms/{term}/enrollment', [TermController::class, 'toggleEnrollment'])->name('terms.enrollment');
    Route::post('terms/{term}/close', [TermController::class, 'close'])->name('terms.close');
    Route::post('terms/{term}/reopen', [TermController::class, 'reopen'])->name('terms.reopen');

    Route::get('audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');

    Route::get('settings', [SettingController::class, 'edit'])->name('settings.edit');
    Route::put('settings', [SettingController::class, 'update'])->name('settings.update');
});

require __DIR__ . '/auth.php';
require __DIR__ . '/reports.php';
require __DIR__ . '/student.php';
