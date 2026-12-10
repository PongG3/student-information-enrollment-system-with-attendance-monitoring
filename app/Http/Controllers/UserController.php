<?php

namespace App\Http\Controllers;

use App\Models\Program;
use App\Models\Student;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\Notify;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use App\Support\Like;

class UserController extends Controller
{
    // Student accounts are created from the student's own record, not here.
    private const ASSIGNABLE_ROLES = ['admin', 'registrar', 'teacher'];

    public function index(Request $request)
    {
        $users = User::query()
            ->when($request->filled('search'), function ($query) use ($request) {
                $like = Like::contains($request->input('search'));
                $query->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('admin_number', 'like', $like));
            })
            ->when($request->filled('role'), fn ($query) => $query->where('role', (string) $request->input('role')))
            ->when($request->filled('status'), fn ($query) => $query->where('is_active', $request->input('status') === 'active'))
            // Program: student accounts whose student record is in that program (staff have no program).
            ->when($request->filled('program'), fn ($query) => $query->whereIn('id',
                Student::where('program_id', (int) $request->input('program'))->whereNotNull('user_id')->select('user_id')))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        // Each student account's program and year, shown under its role.
        $studentOf = Student::with('program:id,code')->whereIn('user_id', $users->pluck('id'))->get(['id', 'user_id', 'program_id', 'year_level'])->keyBy('user_id');

        return view('users.index', [
            'users' => $users,
            'roleLabels' => $this->roleLabels(),
            'programs' => Program::orderBy('code')->get(['id', 'code', 'name']),
            'studentOf' => $studentOf,
        ]);
    }

    /**
     * A user's profile, opened from their name in the list. A student account opens the student's full record;
     * staff get a read-only profile (account, work details, this term's classes for teachers, recent activity).
     */
    public function show(Request $request, User $user)
    {
        if ($user->role === 'student' && ($student = Student::withTrashed()->where('user_id', $user->id)->first())) {
            return redirect()->route('students.show', $student);
        }

        $term = \App\Models\Term::with('academicYear')->where('is_current', true)->first();

        return view('users.show', [
            'user' => $user,
            'roleLabel' => $this->roleLabels()[$user->role] ?? ucfirst($user->role),
            'term' => $term,
            'teaching' => StaffProfileController::teachingLoad($user, $term),
            'lastSignIn' => \App\Models\AuditLog::where('user_id', $user->id)->where('action', 'login')->latest('created_at')->latest('id')->first(),
            'activity' => \App\Models\AuditLog::where('user_id', $user->id)->whereNotIn('action', ['login', 'logout'])
                ->latest('created_at')->latest('id')->limit(10)->get(),
        ]);
    }

    public function create()
    {
        return view('users.form', ['user' => new User(), 'roleOptions' => $this->roleOptions()]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'role' => ['required', Rule::in(self::ASSIGNABLE_ROLES)],
        ]);

        $password = Str::password(12, true, true, false, false);

        $user = new User();
        $user->forceFill([
            'name' => $data['name'],
            'email' => strtolower($data['email']),
            'role' => $data['role'],
            'password' => Hash::make($password),
            'is_active' => true,
            'must_change_password' => true,
            'email_verified_at' => now(),
        ])->save();

        AuditLogger::log('user.created', $user, "Created {$user->role} account for {$user->name}", null, [
            'name' => $user->name, 'email' => $user->email, 'role' => $user->role,
        ]);

        Notify::temporaryPassword($user, true);

        return redirect()->route('users.index')
            ->with('success', 'User created. A link to choose a password was emailed; give them the temporary password below if they need to sign in now.')
            ->with('temp_password', $password)
            ->with('temp_for', $user->email);
    }

    public function edit(User $user)
    {
        return view('users.form', ['user' => $user, 'roleOptions' => $this->roleOptions()]);
    }

    public function update(Request $request, User $user)
    {
        $canChangeRole = $user->role !== 'student';

        $rules = [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user)],
        ];
        if ($canChangeRole) {
            $rules['role'] = ['required', Rule::in(self::ASSIGNABLE_ROLES)];
        }

        $data = $request->validate($rules);

        if ($canChangeRole && $data['role'] !== $user->role) {
            if ($user->is($request->user())) {
                return back()->withErrors(['role' => 'You cannot change your own role.'])->withInput();
            }
            if ($user->role === 'admin' && $this->isLastActiveAdmin($user)) {
                return back()->withErrors(['role' => 'This is the last active administrator.'])->withInput();
            }
        }

        $old = $user->only(['name', 'email', 'role']);
        $data['email'] = strtolower($data['email']);
        $user->forceFill($data)->save();

        // A student's sign-in email is also the email on their record: keep them the same.
        if ($user->role === 'student' && $user->wasChanged('email')) {
            \App\Models\Student::withTrashed()->where('user_id', $user->id)->first()
                ?->forceFill(['email' => $user->email, 'pending_email' => null, 'pending_email_at' => null])->save();
        }

        // A changed email or role takes effect at the next sign-in, on every device.
        if ($user->wasChanged(['email', 'role']) && ! $user->is($request->user())) {
            $this->endSessions($user);
        }

        AuditLogger::log('user.updated', $user, "Updated account of {$user->name}", $old, $user->only(['name', 'email', 'role']));

        return redirect()->route('users.index')->with('success', 'User updated.');
    }

    public function toggleStatus(Request $request, User $user)
    {
        if ($user->is($request->user())) {
            return back()->with('error', 'You cannot deactivate your own account.');
        }

        if ($user->is_active && $user->role === 'admin' && $this->isLastActiveAdmin($user)) {
            return back()->with('error', 'You cannot deactivate the last active administrator.');
        }

        $user->forceFill(['is_active' => ! $user->is_active])->save();

        if (! $user->is_active) {
            $this->endSessions($user);
        }

        AuditLogger::log(
            $user->is_active ? 'user.activated' : 'user.deactivated',
            $user,
            ($user->is_active ? 'Activated' : 'Deactivated') . " account of {$user->name}",
        );

        return back()->with('success', $user->is_active ? 'Account activated.' : 'Account deactivated.');
    }

    /**
     * Deactivate (or activate) several accounts at once, ticked on the list. Your own account and the last active
     * administrator are always left as they are; the message says how many were skipped and why.
     */
    public function bulkStatus(Request $request)
    {
        $data = $request->validate([
            'users' => ['required', 'array', 'min:1', 'max:500'],
            'users.*' => ['integer'],
            'bulk_action' => ['required', Rule::in(['deactivate', 'activate'])],
        ], [
            'users.required' => 'Tick at least one account first.',
        ]);

        $activate = $data['bulk_action'] === 'activate';
        $me = $request->user();
        $changed = 0;
        $skipped = [];

        DB::transaction(function () use ($data, $activate, $me, &$changed, &$skipped) {
            $users = User::whereIn('id', $data['users'])->where('is_active', ! $activate)->orderBy('name')->lockForUpdate()->get();

            foreach ($users as $user) {
                if ($user->is($me)) {
                    $skipped[] = 'your own account';
                    continue;
                }
                if (! $activate && $user->role === 'admin' && $this->isLastActiveAdmin($user)) {
                    $skipped[] = 'the last active administrator';
                    continue;
                }

                $user->forceFill(['is_active' => $activate])->save();
                if (! $activate) {
                    $this->endSessions($user);
                }
                AuditLogger::log($activate ? 'user.activated' : 'user.deactivated', $user,
                    ($activate ? 'Activated' : 'Deactivated') . " account of {$user->name} (batch)");
                $changed++;
            }
        });

        $message = trans_choice($activate ? '{0} No account was activated.|{1} 1 account activated.|[2,*] :count accounts activated.'
            : '{0} No account was deactivated.|{1} 1 account deactivated.|[2,*] :count accounts deactivated.', $changed);
        if ($skipped !== []) {
            $message .= ' Left as they are: ' . implode(' and ', array_unique($skipped)) . '.';
        }

        return back()->with($changed > 0 ? 'success' : 'warning', $message);
    }

    public function resetPassword(Request $request, User $user)
    {
        if ($user->is($request->user())) {
            return back()->with('error', 'Use "Change Password" to change your own password.');
        }

        $password = Str::password(12, true, true, false, false);

        $user->forceFill([
            'password' => Hash::make($password),
            'must_change_password' => true,
        ])->save();

        $this->endSessions($user);

        AuditLogger::log('user.password_reset', $user, "Reset password of {$user->name}");

        Notify::temporaryPassword($user, false);

        return redirect()->route('users.index')
            ->with('success', 'Password reset. A link to choose a new password was emailed; give them the temporary password below if they need to sign in now.')
            ->with('temp_password', $password)
            ->with('temp_for', $user->email);
    }

    private function isLastActiveAdmin(User $user): bool
    {
        return User::where('role', 'admin')
            ->where('is_active', true)
            ->where('id', '!=', $user->id)
            ->doesntExist();
    }

    /** Sign the user out of every device. */
    private function endSessions(User $user): void
    {
        if (config('session.driver') === 'database') {
            DB::table('sessions')->where('user_id', $user->id)->delete();
        }
    }

    private function roleLabels(): array
    {
        $labels = [];
        foreach (['admin', 'registrar', 'teacher', 'student'] as $role) {
            $labels[$role] = config("sidebar.{$role}.role_label", ucfirst($role));
        }

        return $labels;
    }

    private function roleOptions(): array
    {
        return collect(self::ASSIGNABLE_ROLES)
            ->mapWithKeys(fn ($role) => [$role => $this->roleLabels()[$role]])
            ->all();
    }
}
