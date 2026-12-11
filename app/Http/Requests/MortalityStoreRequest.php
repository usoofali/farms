<?php

namespace App\Http\Requests;

use App\Enums\MortalityType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MortalityStoreRequest extends FormRequest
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
            'flock_allocation_id' => ['required', 'integer', 'exists:flock_allocations,id'],
            'record_date' => ['required', 'date'],
            'type' => ['required', Rule::enum(MortalityType::class)],
            'quantity' => ['required', 'integer', 'min:1'],
            'reason' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
