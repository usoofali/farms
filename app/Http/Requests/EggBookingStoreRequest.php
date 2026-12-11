<?php

namespace App\Http\Requests;

use App\Enums\BookingScope;
use App\Enums\PaymentMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EggBookingStoreRequest extends FormRequest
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
            'fulfillment_scope' => ['required', Rule::enum(BookingScope::class)],
            'farm_id' => ['nullable', 'integer', 'exists:farms,id'],
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'egg_grade_id' => ['nullable', 'integer', 'exists:egg_grades,id'],
            'crates_ordered' => ['required', 'integer', 'min:1'],
            'agreed_crate_price' => ['nullable', 'numeric', 'min:0'],
            'promised_date' => ['nullable', 'date'],
            'deposit_amount' => ['nullable', 'numeric', 'min:0'],
            'deposit_method' => ['nullable', Rule::enum(PaymentMethod::class)],
            'deposit_reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
