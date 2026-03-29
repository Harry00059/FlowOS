<?php

namespace App\Services;

use App\Models\Employee;
use Illuminate\Support\Facades\Hash;

/**
 * Shared credential checks for web + API login (legacy MD5 upgrade path included).
 */
final class EmployeeAuthService
{
    public function findByUsername(string $username): ?Employee
    {
        $username = trim($username);
        if ($username === '') {
            return null;
        }

        return Employee::query()->where('username', $username)->first();
    }

    public function passwordIsValid(string $plain, ?string $stored): bool
    {
        $stored = trim((string) $stored);
        if ($stored === '') {
            return false;
        }

        if (Hash::check($plain, $stored)) {
            return true;
        }

        if (preg_match('/^[a-f0-9]{32}$/i', $stored) && hash_equals(strtolower($stored), md5($plain))) {
            return true;
        }

        return false;
    }

    public function upgradeLegacyPasswordIfNeeded(Employee $user, string $plain): void
    {
        $stored = (string) $user->password;

        if (str_starts_with($stored, '$2y$') || str_starts_with($stored, '$argon')) {
            if (Hash::needsRehash($stored)) {
                $user->forceFill(['password' => Hash::make($plain)])->saveQuietly();
            }

            return;
        }

        if (preg_match('/^[a-f0-9]{32}$/i', $stored)) {
            $user->forceFill(['password' => Hash::make($plain)])->saveQuietly();
        }
    }

    /**
     * @return array{0: Employee|null, 1: 'invalid_credentials'|'inactive'|null}
     */
    public function authenticate(string $username, string $password): array
    {
        $username = trim($username);
        $password = (string) $password;

        if ($username === '' || $password === '') {
            return [null, 'invalid_credentials'];
        }

        $user = $this->findByUsername($username);

        if (! $user) {
            return [null, 'invalid_credentials'];
        }

        if ($user->status !== 'active') {
            return [null, 'inactive'];
        }

        if (! $this->passwordIsValid($password, $user->password)) {
            return [null, 'invalid_credentials'];
        }

        $this->upgradeLegacyPasswordIfNeeded($user, $password);

        return [$user->fresh(), null];
    }
}
