<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    /** @var list<string> */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /** @var list<string> */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    public function initials(): string
    {
        return Str::of($this->name)
            ->explode(' ')
            ->filter()
            ->take(2)
            ->map(fn (string $part) => Str::upper(Str::substr($part, 0, 1)))
            ->implode('');
    }

    public function listingClaims(): HasMany
    {
        return $this->hasMany(ListingClaim::class);
    }

    /** Clubs they help run and venues they manage. */
    public function listingRoles(): HasMany
    {
        return $this->hasMany(ListingRole::class);
    }

    /** Their coach profile, once they sign up as a coach. */
    public function coach(): HasOne
    {
        return $this->hasOne(Coach::class);
    }

    public function sessionBookings(): HasMany
    {
        return $this->hasMany(SessionBooking::class);
    }

    /** Lessons they booked with coaches. */
    public function coachBookings(): HasMany
    {
        return $this->hasMany(CoachBooking::class);
    }

    /** Club admins are listing roles, not staff roles, so they don't count here. */
    public function isStaff(): bool
    {
        return $this->roles->isNotEmpty() || $this->permissions->isNotEmpty();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
