<?php

namespace App\Http\Requests;

use App\Enums\PenStatus;
use App\Enums\PenType;
use App\Models\Pen;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PenUpdateRequest extends FormRequest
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
        /** @var Pen $pen */
        $pen = $this->route('pen');

        return [
            'farm_id' => ['required', 'integer', 'exists:farms,id'],
            'code' => [
                'required',
                'string',
                'max:30',
                'alpha_dash',
                Rule::unique('pens', 'code')
                    ->where('farm_id', $this->integer('farm_id'))
                    ->ignore($pen->id),
            ],
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::enum(PenType::class)],
            'capacity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'status' => ['required', Rule::enum(PenStatus::class)],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
