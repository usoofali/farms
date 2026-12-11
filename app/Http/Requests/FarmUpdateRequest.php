<?php

namespace App\Http\Requests;

use App\Enums\FarmStatus;
use App\Models\Farm;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FarmUpdateRequest extends FormRequest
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
        /** @var Farm $farm */
        $farm = $this->route('farm');

        return [
            'code' => ['required', 'string', 'max:20', 'alpha_dash', Rule::unique('farms', 'code')->ignore($farm->id)],
            'name' => ['required', 'string', 'max:150'],
            'location' => ['required', 'string', 'max:150'],
            'address' => ['nullable', 'string', 'max:255'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'phone' => ['nullable', 'string', 'max:30'],
            'status' => ['required', Rule::enum(FarmStatus::class)],
            'established_year' => ['nullable', 'integer', 'min:1950', 'max:2100'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
