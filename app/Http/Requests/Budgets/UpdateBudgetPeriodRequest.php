<?php

namespace App\Http\Requests\Budgets;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateBudgetPeriodRequest extends FormRequest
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
            'name' => 'sometimes|required|string|max:100',
            'start_date' => 'sometimes|required|date',
            'end_date' => 'sometimes|required|date',
        ];
    }

    /**
     * Get the descriptions/examples of the request's body parameters for API docs.
     *
     * @return array<string, array<string, mixed>>
     */
    public function bodyParameters(): array
    {
        return [
            'name' => ['description' => 'Nombre del periodo.', 'example' => 'Octubre 2026'],
            'start_date' => ['description' => 'Fecha de inicio del periodo (YYYY-MM-DD).', 'example' => '2026-10-01'],
            'end_date' => ['description' => 'Fecha de fin del periodo (YYYY-MM-DD). Debe ser mayor o igual a la fecha de inicio.', 'example' => '2026-10-31'],
        ];
    }
}
