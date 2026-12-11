<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class EggBookingReorderRequest extends FormRequest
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
            'ordered_ids' => ['required', 'array', 'min:1'],
            'ordered_ids.*' => ['integer', 'exists:egg_bookings,id'],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
