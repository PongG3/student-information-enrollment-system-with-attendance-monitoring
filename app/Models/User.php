<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token', 'temp_password'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /** An account that is (or becomes) an administrator gets its Admin ID number. It never changes afterwards. */
    protected static function booted(): void
    {
        static::saving(function (self $user) {
            if ($user->role === 'admin' && blank($user->admin_number)) {
                $user->admin_number = \App\Support\AdminNumber::next();
            }
            if ($user->isDirty('admin_number') && filled($user->getOriginal('admin_number'))) {
                $user->admin_number = $user->getOriginal('admin_number');   // an Admin ID is permanent
            }
            // A temporary password is kept only until the password changes any other way (the user chose their own).
            if ($user->isDirty('password') && ! $user->isDirty('temp_password')) {
                $user->temp_password = null;
                $user->temp_password_at = null;
            }
        });
    }

    /** Give the account a new temporary password: it must be changed at the next sign-in. Returns the password. */
    public function issueTemporaryPassword(): string
    {
        $password = \Illuminate\Support\Str::password(12, true, true, false, false);
        $this->forceFill([
            'password' => \Illuminate\Support\Facades\Hash::make($password),
            'must_change_password' => true,
            'temp_password' => $password,
            'temp_password_at' => now(),
        ]);

        return $password;
    }

    /** Up to two initials, for the avatar when there is no photo. */
    public function initials(): string
    {
        return collect(preg_split('/\s+/', trim($this->name)))->filter()->take(2)
            ->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))->implode('');
    }

    /** The staff member's photo (null when none), cache-busted by the file name. */
    public function photoUrl(): ?string
    {
        return $this->photo_path ? route('staff.photo', ['user' => $this->id, 'v' => substr(md5($this->photo_path), 0, 8)]) : null;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'privacy_policy_agreed_at' => 'datetime',
            'temp_password' => 'encrypted',
            'temp_password_at' => 'datetime',
        ];
    }
}
