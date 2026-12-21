<?php

namespace App\Modules\Phones\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePhoneRequest extends FormRequest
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
            'phone_number' => ['sometimes', 'required', 'string', 'max:30'],
            'type' => ['sometimes', 'required', 'string', 'max:30'],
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
            'phone_number.required' => 'O número de telefone é obrigatório.',
            'phone_number.max' => 'O número de telefone não pode ter mais de :max caracteres.',
            'type.required' => 'O tipo de telefone é obrigatório.',
            'type.max' => 'O tipo de telefone não pode ter mais de :max caracteres.',
        ];
    }
}
