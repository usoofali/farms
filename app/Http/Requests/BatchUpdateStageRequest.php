<?php

namespace App\Http\Requests;

use App\Enums\BatchStage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BatchUpdateStageRequest extends FormRequest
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
            'stage' => ['required', Rule::enum(BatchStage::class)],
            'laying_start_date' => ['nullable', 'date'],
        ];
    }
}
