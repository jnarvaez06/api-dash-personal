<?php

namespace App\Http\Controllers\Api;

use App\Enums\MovementType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Budgets\PayBudgetItemRequest;
use App\Http\Requests\Budgets\StoreBudgetItemRequest;
use App\Http\Requests\Budgets\UpdateBudgetItemRequest;
use App\Http\Resources\BudgetItemResource;
use App\Models\BudgetPeriod;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\Response;

#[Group('Budgets', 'Planeación de ingresos y gastos por periodos (quincenal o mensual). Al registrar el valor real de un item se genera un movimiento.')]
class BudgetItemController extends Controller
{
    private const ITEM_EXAMPLE = [
        'id' => 1,
        'budget_period_id' => 1,
        'category_id' => 2,
        'account_id' => 1,
        'goal_id' => null,
        'description' => 'Arriendo',
        'type' => 'expense',
        'nature' => 'fixed',
        'planned_amount' => '1200000.00',
        'due_date' => '2026-10-05',
        'real_amount' => null,
        'paid_at' => null,
        'is_paid' => false,
        'variance' => null,
        'movement_id' => null,
        'created_at' => '2026-10-01T10:00:00.000000Z',
        'updated_at' => '2026-10-01T10:00:00.000000Z',
    ];

    private const PAID_ITEM_EXAMPLE = [
        'real_amount' => '1180000.00',
        'paid_at' => '2026-10-05',
        'is_paid' => true,
        'variance' => '-20000.00',
        'movement_id' => 25,
    ] + self::ITEM_EXAMPLE;

    private const NOT_FOUND = [
        'success' => false,
        'message' => 'Resource not found.',
        'data' => null,
    ];

    /**
     * Campos del item que se reflejan en su movimiento cuando ya está pagado.
     */
    private const SYNCED_FIELDS = ['account_id', 'category_id', 'goal_id', 'description', 'type'];

    #[Endpoint('Create budget item', 'Agrega un item (ingreso o gasto presupuestado) a un periodo. La fecha de pago debe estar dentro del periodo.')]
    #[Response(status: 201, content: [
        'success' => true,
        'message' => 'Budget item created successfully.',
        'data' => self::ITEM_EXAMPLE,
    ])]
    #[Response(status: 404, content: self::NOT_FOUND, description: 'El periodo no existe o no pertenece al usuario autenticado.')]
    #[Response(status: 422, content: [
        'success' => false,
        'message' => 'The due date must be within the budget period.',
        'data' => null,
    ], description: 'Error de validación (incluye fecha de pago fuera del periodo).')]
    public function store(StoreBudgetItemRequest $request, int $budgetPeriod)
    {
        $user = $request->user();
        $period = $user->budgetPeriods()->findOrFail($budgetPeriod);
        $data = $request->validated();

        if ($error = $this->dueDateOutOfPeriod($period, $data['due_date'])) {
            return $error;
        }

        if (($data['goal_id'] ?? null) !== null) {
            if ($error = $this->goalRequiresExpense($data['type'])) {
                return $error;
            }
            $data['category_id'] = null;
        }

        $item = $period->items()->create($data + ['user_id' => $user->id]);

        return response()->json([
            'success' => true,
            'message' => 'Budget item created successfully.',
            'data' => new BudgetItemResource($item->fresh()),
        ], 201);
    }

    #[Endpoint('Update budget item', 'Actualiza un item. Si ya está pagado, los cambios de cuenta, categoría, descripción o tipo se reflejan en su movimiento. Para cambiar el valor real o la fecha de pago use el endpoint de pago.')]
    #[Response(status: 200, content: [
        'success' => true,
        'message' => 'Budget item updated successfully.',
        'data' => self::PAID_ITEM_EXAMPLE,
    ])]
    #[Response(status: 404, content: self::NOT_FOUND, description: 'El item no existe o no pertenece al usuario autenticado.')]
    #[Response(status: 422, content: [
        'success' => false,
        'message' => 'A paid budget item must have an account.',
        'data' => null,
    ], description: 'Error de validación (fecha fuera del periodo o quitar la cuenta de un item pagado).')]
    public function update(UpdateBudgetItemRequest $request, int $budgetItem)
    {
        $item = $request->user()->budgetItems()->with('period', 'movement')->findOrFail($budgetItem);
        $data = $request->validated();

        if (isset($data['due_date']) && ($error = $this->dueDateOutOfPeriod($item->period, $data['due_date']))) {
            return $error;
        }

        if ($item->is_paid && array_key_exists('account_id', $data) && $data['account_id'] === null) {
            return response()->json([
                'success' => false,
                'message' => 'A paid budget item must have an account.',
                'data' => null,
            ], 422);
        }

        $goalId = array_key_exists('goal_id', $data) ? $data['goal_id'] : $item->goal_id;
        if ($goalId !== null) {
            if ($error = $this->goalRequiresExpense($data['type'] ?? $item->type->value)) {
                return $error;
            }
            $data['category_id'] = null;
        }

        DB::transaction(function () use ($item, $data, $goalId) {
            $item->update($data);

            $movementChanges = array_intersect_key($data, array_flip(self::SYNCED_FIELDS));
            if ($item->movement && $movementChanges) {
                $item->movement->update($movementChanges + ['is_transfer' => $goalId !== null]);
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'Budget item updated successfully.',
            'data' => new BudgetItemResource($item->fresh('movement')),
        ]);
    }

    #[Endpoint('Delete budget item', 'Elimina el item y, si estaba pagado, el movimiento que generó.')]
    #[Response(status: 200, content: [
        'success' => true,
        'message' => 'Budget item deleted successfully.',
        'data' => null,
    ])]
    #[Response(status: 404, content: self::NOT_FOUND, description: 'El item no existe o no pertenece al usuario autenticado.')]
    public function destroy(Request $request, int $budgetItem)
    {
        $item = $request->user()->budgetItems()->findOrFail($budgetItem);

        DB::transaction(function () use ($item) {
            $item->movement()->delete();
            $item->delete();
        });

        return response()->json([
            'success' => true,
            'message' => 'Budget item deleted successfully.',
            'data' => null,
        ]);
    }

    #[Endpoint('Pay budget item', 'Registra el valor real del item y genera (o actualiza, si ya estaba pagado) su movimiento en la cuenta indicada o en la cuenta por defecto del item.')]
    #[Response(status: 200, content: [
        'success' => true,
        'message' => 'Budget item paid successfully.',
        'data' => self::PAID_ITEM_EXAMPLE,
    ])]
    #[Response(status: 404, content: self::NOT_FOUND, description: 'El item no existe o no pertenece al usuario autenticado.')]
    #[Response(status: 422, content: [
        'success' => false,
        'message' => 'An account is required to pay this budget item.',
        'data' => null,
    ], description: 'Error de validación (incluye no enviar cuenta cuando el item no tiene una por defecto).')]
    public function pay(PayBudgetItemRequest $request, int $budgetItem)
    {
        $user = $request->user();
        $item = $user->budgetItems()->with('movement', 'goal')->findOrFail($budgetItem);
        $data = $request->validated();

        $accountId = $data['account_id'] ?? $item->account_id;

        if (! $accountId) {
            return response()->json([
                'success' => false,
                'message' => 'An account is required to pay this budget item.',
                'data' => null,
            ], 422);
        }

        if ($item->goal && ! $item->goal->is_active && ! $item->is_paid) {
            return response()->json([
                'success' => false,
                'message' => 'The goal of this budget item is archived.',
                'data' => null,
            ], 422);
        }

        $date = Carbon::parse($data['date'] ?? today())->toDateString();

        DB::transaction(function () use ($user, $item, $data, $accountId, $date) {
            $item->update([
                'real_amount' => $data['real_amount'],
                'paid_at' => $date,
                'account_id' => $accountId,
            ]);

            $movementData = [
                'account_id' => $accountId,
                'category_id' => $item->category_id,
                'goal_id' => $item->goal_id,
                'is_transfer' => $item->goal_id !== null,
                'description' => $data['description'] ?? $item->movement?->description ?? $item->description,
                'amount' => $data['real_amount'],
                'date' => $date,
                'type' => $item->type,
            ];

            if ($item->movement) {
                $item->movement->update($movementData);
            } else {
                $user->movements()->create($movementData + [
                    'budget_item_id' => $item->id,
                ]);
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'Budget item paid successfully.',
            'data' => new BudgetItemResource($item->fresh('movement')),
        ]);
    }

    #[Endpoint('Unpay budget item', 'Revierte el pago del item: elimina su movimiento y limpia el valor real y la fecha de pago.')]
    #[Response(status: 200, content: [
        'success' => true,
        'message' => 'Budget item payment reverted successfully.',
        'data' => self::ITEM_EXAMPLE,
    ])]
    #[Response(status: 404, content: self::NOT_FOUND, description: 'El item no existe o no pertenece al usuario autenticado.')]
    #[Response(status: 409, content: [
        'success' => false,
        'message' => 'Budget item is not paid.',
        'data' => null,
    ], description: 'El item no tiene un pago registrado.')]
    public function unpay(Request $request, int $budgetItem)
    {
        $item = $request->user()->budgetItems()->findOrFail($budgetItem);

        if (! $item->is_paid) {
            return response()->json([
                'success' => false,
                'message' => 'Budget item is not paid.',
                'data' => null,
            ], 409);
        }

        DB::transaction(function () use ($item) {
            $item->movement()->delete();
            $item->update(['real_amount' => null, 'paid_at' => null]);
        });

        return response()->json([
            'success' => true,
            'message' => 'Budget item payment reverted successfully.',
            'data' => new BudgetItemResource($item->fresh('movement')),
        ]);
    }

    private function goalRequiresExpense(string $type)
    {
        if ($type === MovementType::EXPENSE->value) {
            return null;
        }

        return response()->json([
            'success' => false,
            'message' => 'The given data was invalid.',
            'data' => null,
            'errors' => ['goal_id' => ['Only expense items can contribute to a goal.']],
        ], 422);
    }

    private function dueDateOutOfPeriod(BudgetPeriod $period, string $dueDate)
    {
        if (Carbon::parse($dueDate)->between($period->start_date, $period->end_date)) {
            return null;
        }

        return response()->json([
            'success' => false,
            'message' => 'The due date must be within the budget period.',
            'data' => null,
        ], 422);
    }
}
