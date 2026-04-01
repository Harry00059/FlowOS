<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class Employee extends Authenticatable
{
    use HasApiTokens;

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
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'voice_access_override' => 'integer',
        ];
    }

    /**
     * Legacy / imported rows may store role with different casing; normalize for auth + UI checks.
     */
    protected function role(): Attribute
    {
        return Attribute::make(
            get: function (?string $value): string {
                if ($value === null || $value === '') {
                    return '';
                }

                return strtolower(trim($value));
            },
        );
    }

    public function passwordResetRequests(): HasMany
    {
        return $this->hasMany(PasswordResetRequest::class, 'employee_id');
    }

    /**
     * UI prefs row; column is still `user_id` but stores the authenticated employee id.
     *
     * @return HasOne<UserUiPreference, $this>
     */
    public function uiPreference(): HasOne
    {
        return $this->hasOne(UserUiPreference::class, 'user_id', 'id');
    }
}
