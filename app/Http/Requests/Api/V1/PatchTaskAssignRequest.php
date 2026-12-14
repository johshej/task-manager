<?php

namespace App\Http\Requests\Api\V1;

use App\Rules\AssignableUser;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class PatchTaskAssignRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'assigned_to' => ['nullable', 'uuid', new AssignableUser],
            'assigned_ai' => ['nullable', 'string', 'max:255'],
        ];
    }
}
