<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\TaskStatus;
use App\Models\Feature;
use App\Rules\AssignableUser;
use App\Rules\VisibleRecord;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'feature_id' => ['required', 'uuid', new VisibleRecord(Feature::class)],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'status' => ['nullable', Rule::enum(TaskStatus::class)],
            'priority' => ['nullable', 'integer', 'min:0'],
            'assigned_to' => ['nullable', 'uuid', new AssignableUser],
            'assigned_ai' => ['nullable', 'string', 'max:255'],
            'order_index' => ['nullable', 'integer', 'min:0'],
            'tdd' => ['nullable', 'boolean'],
            'ai_mode' => ['nullable', 'string'],
            'environment' => ['nullable', 'string', 'max:100'],
        ];
    }
}
