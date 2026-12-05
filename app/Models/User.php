<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\Role;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * `role` is deliberately not fillable: a sign-up form must never be able
     * to make itself admin. Set it with forceFill() or the factory state.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'role' => 'pembeli',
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
            'password' => 'hashed',
            'role' => Role::class,
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === Role::Admin;
    }

    public function isBuyer(): bool
    {
        return $this->role === Role::Pembeli;
    }

    /** URL of this user's dashboard (admin or buyer). */
    public function homeUrl(): string
    {
        return route($this->role->homeRoute(), absolute: false);
    }

    /** The buyer's customer profile (null for admins and admin-created customers). */
    public function customer(): HasOne
    {
        return $this->hasOne(Customer::class);
    }
}
