<?php

namespace App\Modules\Addresses\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateAddressRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'type' => ['sometimes', 'required', 'string', 'max:30'],
            'street' => ['sometimes', 'required', 'string', 'max:255'],
            'city' => ['sometimes', 'required', 'string', 'max:100'],
            'province' => ['sometimes', 'nullable', 'string', 'max:100'],
            'country' => ['sometimes', 'nullable', 'string', 'max:100'],
            'postal_code' => ['sometimes', 'nullable', 'string', 'max:20'],
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'street.required' => 'A rua é obrigatória.',
            'street.max' => 'A rua não pode ter mais de :max caracteres.',
            'city.required' => 'A cidade é obrigatória.',
            'city.max' => 'A cidade não pode ter mais de :max caracteres.',
            'type.required' => 'O tipo de endereço é obrigatório.',
            'type.max' => 'O tipo de endereço não pode ter mais de :max caracteres.',
            'province.max' => 'A província não pode ter mais de :max caracteres.',
            'country.max' => 'O país não pode ter mais de :max caracteres.',
            'postal_code.max' => 'O código postal não pode ter mais de :max caracteres.',
        ];
    }
}
