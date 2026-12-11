<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class BroodingLogStoreRequest extends FormRequest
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
            'log_date' => ['required', 'date'],
            'observation' => ['required', 'string', 'max:2000'],
            'temperature_notes' => ['nullable', 'string', 'max:255'],
        ];
    }
}
