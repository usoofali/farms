<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class VaccinationCompleteRequest extends FormRequest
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
            'administered_date' => ['required', 'date'],
            'birds_vaccinated' => ['required', 'integer', 'min:1'],
            'administered_by' => ['required', 'string', 'max:150'],
            'inventory_item_id' => ['nullable', 'integer', 'exists:inventory_items,id'],
            'quantity_used' => ['nullable', 'numeric', 'gt:0'],
            'inventory_unit' => ['nullable', 'string', 'max:30'],
            'observations' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
