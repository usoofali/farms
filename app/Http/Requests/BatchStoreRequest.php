<?php

namespace App\Http\Requests;

use App\Enums\BatchStage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BatchStoreRequest extends FormRequest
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
            'origin_farm_id' => ['required', 'integer', 'exists:farms,id'],
            'supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'],
            'pen_id' => ['nullable', 'integer', 'exists:pens,id'],
            'breed' => ['nullable', 'string', 'max:100'],
            'hatch_date' => ['required', 'date'],
            'arrival_date' => ['required', 'date', 'after_or_equal:hatch_date'],
            'ordered_quantity' => ['nullable', 'integer', 'min:1'],
            'initial_quantity' => ['required', 'integer', 'min:1'],
            'unit_cost' => ['nullable', 'numeric', 'min:0'],
            'total_cost' => ['nullable', 'numeric', 'min:0'],
            'quantity_variance_reason' => ['nullable', 'string', 'max:1000'],
            'brooding_start_date' => ['nullable', 'date'],
            'expected_transfer_date' => ['nullable', 'date'],
            'stage' => ['nullable', Rule::enum(BatchStage::class)],
            'arrival_notes' => ['nullable', 'string', 'max:2000'],
            'capacity_override' => ['boolean'],
            'override_reason' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
