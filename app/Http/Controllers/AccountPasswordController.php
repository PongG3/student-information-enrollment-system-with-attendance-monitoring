<?php

namespace App\Http\Controllers;

use App\Support\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class AccountPasswordController extends Controller
{
    /**
     * Changing a password is done in My Profile (a window opened there). Only a forced change, after an administrator
     * reset the password, keeps this page, because nothing else can be opened until it is done.
     */
    public function edit(Request $request)
    {
        if (! $request->user()->must_change_password) {
            return redirect()->to($this->profileUrl($request) . '?change=password');
        }

        return view('account.password', ['forced' => true]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', 'different:current_password', Password::min(12)->letters()->mixedCase()->numbers()],
        ]);

        $user = $request->user();
        $wasForced = (bool) $user->must_change_password;
        $user->forceFill([
            'password' => Hash::make($data['password']),
            'must_change_password' => false,
        ])->save();

        $request->session()->regenerate();

        AuditLogger::log('password.changed', $user, 'Changed own password');

        return redirect()->to($wasForced ? route('dashboard') : $this->profileUrl($request))
            ->with('success', 'Your password was changed.');
    }

    private function profileUrl(Request $request): string
    {
        return $request->user()->role === 'student' ? route('student.profile') : route('profile.show');
    }
}
