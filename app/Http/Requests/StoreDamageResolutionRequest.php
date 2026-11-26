<?php

namespace App\Http\Requests;

use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDamageResolutionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'resolution_type' => ['required', Rule::in(['cash', 'store_credit', 'replacement'])],
            'amount' => [$this->input('resolution_type') !== 'replacement' ? 'required' : 'nullable', 'nullable', 'numeric', 'min:0.01', Money::maxRule()],
            'notes' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'amount.max' => Money::maxMessage(),
        ];
    }
}
