<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Model;

/** An id of a record the acting user is allowed to see: unlike the `exists` rule this respects the team scopes. */
class VisibleRecord implements ValidationRule
{
    /** @param class-string<Model> $modelClass */
    public function __construct(private string $modelClass) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! $this->modelClass::query()->whereKey($value)->exists()) {
            $fail('The selected :attribute is invalid.');
        }
    }
}
