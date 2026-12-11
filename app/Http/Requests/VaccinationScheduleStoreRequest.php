<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class VaccinationScheduleStoreRequest extends FormRequest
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
            'vaccine_name' => ['required', 'string', 'max:150'],
            'target_age_days' => ['required', 'integer', 'min:0', 'max:1000'],
            'administration_method' => ['nullable', 'string', 'max:100'],
            'dosage_notes' => ['nullable', 'string', 'max:500'],
        ];
    }
}
