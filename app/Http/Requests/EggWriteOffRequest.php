<?php

namespace App\Http\Requests;

use App\Enums\EggStockMovementType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EggWriteOffRequest extends FormRequest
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
            'farm_id' => ['required', 'integer', 'exists:farms,id'],
            'egg_grade_id' => ['required', 'integer', 'exists:egg_grades,id'],
            'movement_date' => ['required', 'date'],
            'type' => ['required', Rule::in([EggStockMovementType::DamagedWriteoff->value, EggStockMovementType::Adjustment->value])],
            'crates' => ['nullable', 'integer', 'min:0'],
            'loose_eggs' => ['nullable', 'integer', 'min:0'],
            'reason' => ['required', 'string', 'max:500'],
        ];
    }
}
