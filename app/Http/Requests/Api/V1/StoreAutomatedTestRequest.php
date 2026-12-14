<?php

namespace App\Http\Requests\Api\V1;

use App\Models\TestScenario;
use App\Rules\VisibleRecord;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreAutomatedTestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'test_scenario_id' => ['required', 'uuid', new VisibleRecord(TestScenario::class)],
            'name' => ['required', 'string', 'max:255'],
            'file_path' => ['nullable', 'string', 'max:255'],
            'kind' => ['nullable', 'string', 'max:50'],
            'description' => ['nullable', 'string'],
            'order_index' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
