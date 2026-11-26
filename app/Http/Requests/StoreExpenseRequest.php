<?php

namespace App\Http\Requests;

use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;

class StoreExpenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'expense_category_id' => ['required', 'exists:expense_categories,id'],
            'description' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'min:0.01', Money::maxRule()],
            'expense_date' => ['required', 'date', 'after_or_equal:2000-01-01', 'before_or_equal:'.now()->addDay()->toDateString()],
        ];
    }

    public function messages(): array
    {
        return [
            'amount.max' => Money::maxMessage(),
            'expense_date.before_or_equal' => 'The expense date can\'t be in the future.',
            'expense_date.after_or_equal' => 'That date is too far in the past.',
        ];
    }
}
