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
#[Hidden(['password', 'remember_token'])]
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
        });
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
        ];
    }
}
