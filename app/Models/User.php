<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * is_admin is deliberately NOT listed: mass assignment (create($request->all()),
     * fill(...)) can never make someone an administrator. Only code that sets
     * $user->is_admin explicitly can, which is AdminUserSeeder.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed', // a plain password assigned here is hashed automatically (bcrypt)
            'is_admin' => 'boolean',
        ];
    }

    /**
     * The read-only demonstration administrator (config/admin.php demo_email):
     * may view the Admin Panel but not change anything (EnsureUserIsAdmin).
     */
    public function isDemo(): bool
    {
        $demoEmail = (string) config('admin.demo_email');

        return $demoEmail !== '' && strcasecmp((string) $this->email, $demoEmail) === 0;
    }
}
