<?php

namespace App\Http\Requests\Budgets;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class DuplicateBudgetPeriodRequest extends FormRequest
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
            'only_fixed' => 'sometimes|boolean',
            'start_date' => 'nullable|required_with:end_date|date',
            'end_date' => 'sometimes|nullable|date|after_or_equal:start_date',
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
            'name' => ['description' => 'Nombre del nuevo periodo. Si se omite se usa el nombre del periodo original.', 'example' => 'Noviembre 2026'],
            'only_fixed' => ['description' => 'Si es true, solo se copian los items de naturaleza fija (fixed).', 'example' => false],
            'start_date' => ['description' => 'Fecha de inicio del nuevo periodo (YYYY-MM-DD). Si se envía, todos los items copiados quedan con esta fecha de pago. Si se omite, el periodo inicia el día después de que termina el original.', 'example' => '2026-11-01'],
            'end_date' => ['description' => 'Fecha de fin del nuevo periodo (YYYY-MM-DD). Requiere start_date. Si se omite se calcula según la frecuencia a partir de la fecha de inicio.', 'example' => '2026-11-30'],
        ];
    }
}
