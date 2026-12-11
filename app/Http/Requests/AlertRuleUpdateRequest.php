<?php

namespace App\Http\Requests;

use App\Enums\AlertSeverity;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AlertRuleUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'severity' => ['required', Rule::enum(AlertSeverity::class)],
            'notify_email' => ['required', 'boolean'],
            'is_active' => ['required', 'boolean'],
            'criteria' => ['required', 'array'],
        ];
    }
}
