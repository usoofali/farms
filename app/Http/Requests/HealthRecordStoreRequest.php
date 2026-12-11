<?php

namespace App\Http\Requests;

use App\Enums\HealthRecordType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class HealthRecordStoreRequest extends FormRequest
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
            'poultry_batch_id' => ['required', 'integer', 'exists:poultry_batches,id'],
            'pen_id' => ['nullable', 'integer', 'exists:pens,id'],
            'record_date' => ['required', 'date'],
            'type' => ['required', Rule::enum(HealthRecordType::class)],
            'title' => ['required', 'string', 'max:180'],
            'medication_name' => ['nullable', 'string', 'max:150'],
            'dosage' => ['nullable', 'string', 'max:100'],
            'cost' => ['nullable', 'numeric', 'min:0'],
            'vet_name' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
