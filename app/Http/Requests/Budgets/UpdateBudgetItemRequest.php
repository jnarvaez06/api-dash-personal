<?php

namespace App\Http\Requests\Budgets;

use App\Enums\BudgetNature;
use App\Enums\MovementType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBudgetItemRequest extends FormRequest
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
        // La meta actual sigue siendo válida aunque se haya archivado.
        $currentGoalId = $this->user()?->budgetItems()->whereKey($this->route('budgetItem'))->value('goal_id');

        return [
            'category_id' => [
                'sometimes', 'nullable',
                Rule::exists('categories', 'id')->where('user_id', $this->user()?->id),
            ],
            'account_id' => [
                'sometimes', 'nullable',
                Rule::exists('accounts', 'id')
                    ->where('user_id', $this->user()?->id)
                    ->where('is_active', true),
            ],
            'goal_id' => [
                'sometimes', 'nullable',
                Rule::exists('goals', 'id')
                    ->where('user_id', $this->user()?->id)
                    ->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $currentGoalId)),
            ],
            'description' => ['sometimes', 'required', 'string', 'max:255'],
            'type' => ['sometimes', 'required', Rule::enum(MovementType::class)->only([MovementType::INCOME, MovementType::EXPENSE])],
            'nature' => ['sometimes', 'required', Rule::enum(BudgetNature::class)],
            'planned_amount' => ['sometimes', 'required', 'numeric', 'min:0.01'],
            'due_date' => ['sometimes', 'required', 'date'],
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
            'category_id' => ['description' => 'Id de una categoría propia del usuario autenticado.', 'example' => 1],
            'account_id' => ['description' => 'Id de una cuenta activa propia, usada por defecto al registrar el valor real.', 'example' => 1],
            'goal_id' => ['description' => 'Id de una meta activa propia: al pagar el item se registra un aporte. Solo para type expense; el item queda sin categoría.', 'example' => null],
            'description' => ['description' => 'Descripción del item.', 'example' => 'Arriendo'],
            'type' => ['description' => 'Tipo del item. Valores válidos: income, expense.', 'example' => 'expense'],
            'nature' => [
                'description' => 'Naturaleza del item. Valores válidos: '.implode(', ', array_column(BudgetNature::cases(), 'value')).'.',
                'example' => 'fixed',
            ],
            'planned_amount' => ['description' => 'Valor presupuestado.', 'example' => 1200000],
            'due_date' => ['description' => 'Fecha de pago (YYYY-MM-DD). Debe estar dentro del periodo.', 'example' => '2026-10-05'],
        ];
    }
}
