<?php

namespace App\Http\Requests;

use App\Enums\FinancialTransactionType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FinancialTransactionStoreRequest extends FormRequest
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
            'financial_account_id' => ['required', 'integer', 'exists:financial_accounts,id'],
            'farm_id' => ['nullable', 'integer', 'exists:farms,id'],
            'transaction_date' => ['required', 'date'],
            'type' => ['required', Rule::in([FinancialTransactionType::Inflow->value, FinancialTransactionType::Outflow->value])],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'category' => ['required', 'string', 'max:64'],
            'description' => ['required', 'string', 'max:255'],
        ];
    }
}
