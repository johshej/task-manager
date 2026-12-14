<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\FeatureStatus;
use App\Models\Epic;
use App\Rules\AssignableUser;
use App\Rules\VisibleRecord;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreFeatureRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'epic_id' => ['required', 'uuid', new VisibleRecord(Epic::class)],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'status' => ['nullable', Rule::enum(FeatureStatus::class)],
            'order_index' => ['nullable', 'integer', 'min:0'],
            'assigned_to' => ['nullable', 'uuid', new AssignableUser],
            'assigned_ai' => ['nullable', 'string', 'max:255'],
            'tdd' => ['nullable', 'boolean'],
            'ai_mode' => ['nullable', 'string'],
            'environment' => ['nullable', 'string', 'max:100'],
        ];
    }
}
