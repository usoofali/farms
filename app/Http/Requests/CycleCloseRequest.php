<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CycleCloseRequest extends FormRequest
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
            'end_date' => ['nullable', 'date'],
            'closure_notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
