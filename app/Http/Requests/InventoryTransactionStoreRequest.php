<?php

namespace App\Http\Requests;

use App\Enums\InventoryTransactionType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InventoryTransactionStoreRequest extends FormRequest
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
            'inventory_item_id' => ['required', 'integer', 'exists:inventory_items,id'],
            'type' => ['required', Rule::enum(InventoryTransactionType::class)],
            'input_quantity' => ['required', 'numeric'],
            'input_unit' => ['required', 'string', 'max:30'],
            'transaction_date' => ['required', 'date'],
            'poultry_batch_id' => ['nullable', 'integer', 'exists:poultry_batches,id'],
            'pen_id' => ['nullable', 'integer', 'exists:pens,id'],
            'unit_cost' => ['nullable', 'numeric', 'min:0'],
            'reason' => ['nullable', 'string', 'max:500'],
            'allow_negative' => ['boolean'],
        ];
    }
}
