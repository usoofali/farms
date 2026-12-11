<?php

namespace App\Http\Requests;

use App\Enums\DisposalMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FlockDisposalStoreRequest extends FormRequest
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
            'disposal_date' => ['required', 'date'],
            'method' => ['required', Rule::enum(DisposalMethod::class)],
            'quantity' => ['required', 'integer', 'min:1'],
            'unit_price' => ['nullable', 'numeric', 'min:0'],
            'total_amount' => ['nullable', 'numeric', 'min:0'],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'reason' => ['required', 'string', 'max:1000'],
        ];
    }
}
