<?php

namespace App\Policies;

use App\Models\UserUiPreference;
use Illuminate\Contracts\Auth\Authenticatable;

class UserUiPreferencePolicy
{
    public function view(Authenticatable $user, UserUiPreference $pref): bool
    {
        return (int) $user->getAuthIdentifier() === (int) $pref->user_id;
    }

    public function update(Authenticatable $user, UserUiPreference $pref): bool
    {
        return (int) $user->getAuthIdentifier() === (int) $pref->user_id;
    }
}
