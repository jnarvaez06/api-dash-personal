<?php

namespace App\Http\Requests\Movements;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexMovementRequest extends FormRequest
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
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'date_from' => 'nullable|date',
            'date_to' => 'nullable|date|after_or_equal:date_from',
            'account_id' => [
                'nullable',
                Rule::exists('accounts', 'id')->where('user_id', $this->user()?->id),
            ],
            'category_id' => [
                'nullable',
                Rule::exists('categories', 'id')->where('user_id', $this->user()?->id),
            ],
            'goal_id' => [
                'nullable',
                Rule::exists('goals', 'id')->where('user_id', $this->user()?->id),
            ],
            'page' => 'nullable|integer|min:1',
        ];
    }

    /**
     * Get the descriptions/examples of the request's query parameters for API docs.
     *
     * @return array<string, array<string, mixed>>
     */
    public function queryParameters(): array
    {
        return [
            'date_from' => ['description' => 'Fecha inicial inclusiva (YYYY-MM-DD).', 'example' => '2026-08-01'],
            'date_to' => ['description' => 'Fecha final inclusiva (YYYY-MM-DD). Debe ser igual o posterior a date_from.', 'example' => '2026-08-31'],
            'account_id' => ['description' => 'Id de una cuenta propia del usuario autenticado.', 'example' => 1],
            'category_id' => ['description' => 'Id de una categoría propia del usuario autenticado.', 'example' => 1],
            'goal_id' => ['description' => 'Id de una meta propia: devuelve solo sus aportes y retiros.', 'example' => 1],
            'page' => ['description' => 'Número de página.', 'example' => 1],
        ];
    }
}
