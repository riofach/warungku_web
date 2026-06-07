<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Owner/Kasir account mirror of auth.users.
 *
 * The PK is the same UUID as auth.users.id (FK enforced at DB level).
 * Authentication is handled by Supabase on the Flutter side; this model
 * exists only for Laravel-side queries and seeder access.
 */
class User extends Authenticatable
{
    use HasFactory, HasUuids, Notifiable;

    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'name',
        'email',
        'role',
        'email_verified_at',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
        ];
    }
}
