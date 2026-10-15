<?php

namespace App\Http\Requests\Budgets;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PayBudgetItemRequest extends FormRequest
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
            'real_amount' => 'required|numeric|min:0.01',
            'date' => 'sometimes|required|date',
            'account_id' => [
                'sometimes',
                'required',
                Rule::exists('accounts', 'id')
                    ->where('user_id', $this->user()?->id)
                    ->where('is_active', true),
            ],
            'description' => 'sometimes|required|string|max:255',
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
            'real_amount' => ['description' => 'Valor real pagado o recibido.', 'example' => 1180000],
            'date' => ['description' => 'Fecha del pago (YYYY-MM-DD). Por defecto la fecha actual.', 'example' => '2026-10-05'],
            'account_id' => ['description' => 'Id de una cuenta activa propia. Por defecto la cuenta del item.', 'example' => 1],
            'description' => ['description' => 'Descripción del movimiento. Por defecto la descripción del item.', 'example' => 'Pago arriendo octubre'],
        ];
    }
}
