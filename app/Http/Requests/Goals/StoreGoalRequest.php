<?php

namespace App\Http\Requests\Goals;

use App\Enums\GoalYieldFrequency;
use App\Models\Goal;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreGoalRequest extends FormRequest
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
            'description' => 'required|string|max:255',
            'target_amount' => 'required|numeric|min:0.01|max:9999999999999.99',
            'annual_rate' => 'nullable|numeric|min:0.01|max:100',
            'yield_frequency' => ['nullable', 'required_with:annual_rate', Rule::enum(GoalYieldFrequency::class)],
            'initial_balance' => 'sometimes|required|numeric|min:0|max:9999999999999.99',
            'initial_date' => 'sometimes|required|date|after_or_equal:2000-01-01|before_or_equal:'.Goal::today(),
            'is_active' => 'sometimes|boolean',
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
            'description' => ['description' => 'Descripción de la meta.', 'example' => 'Viaje a Japón'],
            'target_amount' => ['description' => 'Valor que se quiere alcanzar.', 'example' => 10000000],
            'annual_rate' => ['description' => 'Interés efectivo anual (EA) en porcentaje. Opcional.', 'example' => 10],
            'yield_frequency' => [
                'description' => 'Corte de los rendimientos, obligatorio si hay annual_rate. Valores válidos: '.implode(', ', array_column(GoalYieldFrequency::cases(), 'value')).'.',
                'example' => 'daily',
            ],
            'initial_balance' => ['description' => 'Saldo que ya tiene la meta; no se descuenta de ninguna cuenta. Por defecto 0.', 'example' => 500000],
            'initial_date' => ['description' => 'Fecha desde la que rinde el saldo inicial (YYYY-MM-DD). Por defecto hoy; no puede ser futura.', 'example' => '2026-12-01'],
            'is_active' => ['description' => 'Si la meta está activa. Opcional, default `true`.', 'example' => true],
        ];
    }
}
