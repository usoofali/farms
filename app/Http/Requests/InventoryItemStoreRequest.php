<?php

namespace App\Http\Requests;

use App\Enums\FeedStage;
use App\Enums\InventoryCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InventoryItemStoreRequest extends FormRequest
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
            'sku' => [
                'required',
                'string',
                'max:60',
                'alpha_dash',
                Rule::unique('inventory_items', 'sku')->where('farm_id', $this->integer('farm_id')),
            ],
            'name' => ['required', 'string', 'max:150'],
            'category' => ['required', Rule::enum(InventoryCategory::class)],
            'feed_stage' => ['nullable', Rule::enum(FeedStage::class)],
            'base_unit' => ['required', 'string', 'max:30'],
            'default_pack_unit' => ['required', 'string', 'max:30'],
            'pack_weight_kg' => ['nullable', 'numeric', 'min:0.001'],
            'reorder_level' => ['required', 'numeric', 'min:0'],
            'unit_cost' => ['required', 'numeric', 'min:0'],
        ];
    }
}
