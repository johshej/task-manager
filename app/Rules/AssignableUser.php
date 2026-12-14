<?php

namespace App\Rules;

use App\Support\TeamAccess;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** A user who may be assigned something: someone who is in at least one of the same teams as the acting user. */
class AssignableUser implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $user = TeamAccess::user();

        if ($user === null || ! is_string($value) || ! TeamAccess::colleagueIds($user)->where('user_id', $value)->exists()) {
            $fail('The selected :attribute is invalid.');
        }
    }
}
