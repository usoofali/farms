<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class InventoryTransferReceiveRequest extends FormRequest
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
            'received_date' => ['nullable', 'date'],
            'discrepancy_notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => ['required', 'integer', 'exists:inventory_transfer_items,id'],
            'items.*.quantity_received_base' => ['required', 'numeric', 'min:0'],
            'items.*.discrepancy_reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
