<?php

namespace App\Http\Requests;

use App\Enums\PaymentMethod;
use App\Enums\SaleProductType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaleStoreRequest extends FormRequest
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
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'egg_booking_id' => ['nullable', 'integer', 'exists:egg_bookings,id'],
            'sale_date' => ['required', 'date'],
            'discount_amount' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'reservation_override' => ['nullable', 'boolean'],
            'reservation_override_reason' => ['nullable', 'string', 'max:500'],
            'amount_paid' => ['nullable', 'numeric', 'min:0'],
            'payment_method' => ['nullable', Rule::enum(PaymentMethod::class)],
            'payment_reference' => ['nullable', 'string', 'max:120'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_type' => ['required', Rule::enum(SaleProductType::class)],
            'items.*.egg_grade_id' => ['nullable', 'integer', 'exists:egg_grades,id'],
            'items.*.poultry_batch_id' => ['nullable', 'integer', 'exists:poultry_batches,id'],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.unit' => ['required', 'string', 'max:32'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.01'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
        ];
    }
}
