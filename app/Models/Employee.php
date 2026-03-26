<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

class Employee extends Authenticatable
{
    /**
     * Legacy `employees` table has no `updated_at` column (only `created_at`).
     */
    public const UPDATED_AT = null;

    protected $table = 'employees';

    protected $fillable = [
        'name',
        'username',
        'password',
        'role',
        'status',
        'mobile',
        'email',
        'phone',
        'divisions',
        'allowed_calculators',
        'voice_access_override',
        'preferred_language',
        'division_id',
    ];

    protected $hidden = [
        'password',
    ];

    protected function casts(): array
    {
        return [
            'voice_access_override' => 'integer',
        ];
    }
}
