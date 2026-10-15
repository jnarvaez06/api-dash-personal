<?php

namespace App\Http\Requests\Budgets;

use App\Enums\BudgetFrequency;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBudgetPeriodRequest extends FormRequest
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
            'name' => 'required|string|max:100',
            'frequency' => ['required', Rule::enum(BudgetFrequency::class)],
            'start_date' => 'required|date',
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
            'name' => ['description' => 'Nombre del periodo.', 'example' => 'Octubre 2026'],
            'frequency' => [
                'description' => 'Frecuencia del periodo. Valores válidos: '.implode(', ', array_column(BudgetFrequency::cases(), 'value')).'.',
                'example' => 'monthly',
            ],
            'start_date' => ['description' => 'Fecha de inicio del periodo (YYYY-MM-DD).', 'example' => '2026-10-01'],
            'end_date' => ['description' => 'Fecha de fin del periodo (YYYY-MM-DD). Si se omite se calcula según la frecuencia: mensual = inicio + 1 mes - 1 día, quincenal = inicio + 14 días.', 'example' => '2026-10-31'],
        ];
    }
}
