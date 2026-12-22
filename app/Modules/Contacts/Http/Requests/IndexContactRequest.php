<?php

namespace App\Modules\Contacts\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexContactRequest extends FormRequest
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
        $userId = $this->user('api')?->getKey();

        return [
            'search' => ['nullable', 'string', 'max:255'],
            'category_id' => [
                'nullable',
                'integer',
                Rule::exists('categories', 'id')->where('user_id', $userId),
            ],
            'company' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'is_favorite' => ['nullable', 'in:true,false,1,0'],
            'sort_by' => ['nullable', 'string', Rule::in(['id', 'name', 'email', 'company', 'created_at', 'updated_at'])],
            'sort_order' => ['nullable', 'string', Rule::in(['asc', 'desc'])],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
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
            'category_id.integer' => 'A categoria indicada não é válida.',
            'category_id.exists' => 'A categoria indicada não existe.',
            'is_favorite.in' => 'O filtro de favoritos deve ser true ou false.',
            'sort_by.in' => 'A ordenação deve ser por id, name, email, company, created_at ou updated_at.',
            'sort_order.in' => 'A direção da ordenação deve ser asc ou desc.',
            'per_page.integer' => 'O número de resultados por página deve ser um número inteiro.',
            'per_page.min' => 'O número de resultados por página deve ser pelo menos :min.',
            'per_page.max' => 'O número de resultados por página não pode ser superior a :max.',
            'page.min' => 'A página deve ser pelo menos :min.',
        ];
    }
}
