<?php

namespace App\Http\Requests;

use App\Enums\MortalityType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DailyPenLogStoreRequest extends FormRequest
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
            'daily_log_uuid' => ['nullable', 'uuid'],
            'pen_id' => ['required', 'integer', 'exists:pens,id'],
            'flock_allocation_id' => ['nullable', 'integer', 'exists:flock_allocations,id'],
            'log_date' => ['required', 'date'],
            'eggs' => ['nullable', 'array'],
            'eggs.*.egg_grade_id' => ['required', 'integer', 'exists:egg_grades,id'],
            'eggs.*.crates' => ['nullable', 'integer', 'min:0'],
            'eggs.*.loose_eggs' => ['nullable', 'integer', 'min:0'],
            'mortality_quantity' => ['nullable', 'integer', 'min:0'],
            'mortality_type' => ['nullable', Rule::enum(MortalityType::class)],
            'mortality_reason' => ['nullable', 'string', 'max:255'],
            'feed_item_id' => ['nullable', 'integer', 'exists:inventory_items,id'],
            'feed_quantity' => ['nullable', 'numeric', 'min:0'],
            'feed_unit' => ['nullable', 'string', 'max:30'],
            'split_feed_across_pen' => ['boolean'],
            'medication_name' => ['nullable', 'string', 'max:150'],
            'medication_dosage' => ['nullable', 'string', 'max:100'],
            'medication_cost' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
