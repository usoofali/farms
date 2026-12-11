<?php

namespace App\Http\Requests;

use App\Enums\SaleReturnCondition;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaleReturnStoreRequest extends FormRequest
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
            'sale_item_id' => ['required', 'integer', 'exists:sale_items,id'],
            'return_date' => ['required', 'date'],
            'quantity' => ['required', 'numeric', 'min:0.01'],
            'condition' => ['required', Rule::enum(SaleReturnCondition::class)],
            'refund_amount' => ['nullable', 'numeric', 'min:0'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ];
    }
}
