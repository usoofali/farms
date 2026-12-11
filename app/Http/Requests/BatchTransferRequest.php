<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class BatchTransferRequest extends FormRequest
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
            'from_allocation_id' => ['required', 'integer', 'exists:flock_allocations,id'],
            'to_pen_id' => ['required', 'integer', 'exists:pens,id'],
            'transfer_date' => ['required', 'date'],
            'quantity' => ['required', 'integer', 'min:1'],
            'capacity_override' => ['boolean'],
            'override_reason' => ['nullable', 'string', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
