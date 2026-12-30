<?php

namespace App\Http\Controllers\Api;

use App\Enums\BudgetFrequency;
use App\Enums\BudgetNature;
use App\Http\Controllers\Controller;
use App\Http\Requests\Budgets\DuplicateBudgetPeriodRequest;
use App\Http\Requests\Budgets\StoreBudgetPeriodRequest;
use App\Http\Requests\Budgets\UpdateBudgetPeriodRequest;
use App\Http\Resources\BudgetPeriodResource;
use App\Models\Movements;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\Response;

#[Group('Budgets', 'Planeación de ingresos y gastos por periodos (quincenal o mensual). Al registrar el valor real de un item se genera un movimiento.')]
class BudgetPeriodController extends Controller
{
    private const PERIOD_EXAMPLE = [
        'id' => 1,
        'name' => 'Octubre 2026',
        'frequency' => 'monthly',
        'start_date' => '2026-10-01',
        'end_date' => '2026-10-31',
        'created_at' => '2026-10-01T10:00:00.000000Z',
        'updated_at' => '2026-10-01T10:00:00.000000Z',
    ];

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
        'real_amount' => '1180000.00',
        'paid_at' => '2026-10-05',
        'is_paid' => true,
        'variance' => '-20000.00',
        'movement_id' => 25,
        'created_at' => '2026-10-01T10:00:00.000000Z',
        'updated_at' => '2026-10-05T10:00:00.000000Z',
    ];

    private const SUMMARY_EXAMPLE = [
        'planned_income' => '4000000.00',
        'planned_expense' => '1200000.00',
        'planned_goals' => '0.00',
        'planned_balance' => '2800000.00',
        'real_income' => '0.00',
        'real_expense' => '1180000.00',
        'real_goals' => '0.00',
        'real_balance' => '-1180000.00',
        'paid_count' => 1,
        'pending_count' => 1,
    ];

    #[Endpoint('List budget periods', 'Periodos de planeación del usuario autenticado, paginados de a 15, más recientes primero por fecha de inicio.')]
    #[Response(status: 200, content: [
        'success' => true,
        'message' => 'Budget periods retrieved successfully.',
        'data' => [
            'data' => [self::PERIOD_EXAMPLE],
            'links' => ['first' => 'http://dashpersonal.test/api/budget-periods?page=1', 'last' => 'http://dashpersonal.test/api/budget-periods?page=1', 'prev' => null, 'next' => null],
            'meta' => ['current_page' => 1, 'from' => 1, 'last_page' => 1, 'path' => 'http://dashpersonal.test/api/budget-periods', 'per_page' => 15, 'to' => 1, 'total' => 1],
        ],
    ])]
    public function index(Request $request)
    {
        $periods = $request->user()
            ->budgetPeriods()
            ->latest('start_date')
            ->paginate(15);

        return response()->json([
            'success' => true,
            'message' => 'Budget periods retrieved successfully.',
            'data' => BudgetPeriodResource::collection($periods)->response()->getData(true),
        ]);
    }

    #[Endpoint('Create budget period', 'Crea un periodo de planeación. Si no se envía end_date se calcula según la frecuencia.')]
    #[Response(status: 201, content: [
        'success' => true,
        'message' => 'Budget period created successfully.',
        'data' => self::PERIOD_EXAMPLE,
    ])]
    #[Response(status: 422, content: [
        'success' => false,
        'message' => 'The given data was invalid.',
        'data' => null,
        'errors' => ['frequency' => ['The selected frequency is invalid.']],
    ], description: 'Error de validación.')]
    public function store(StoreBudgetPeriodRequest $request)
    {
        $data = $request->validated();
        $frequency = BudgetFrequency::from($data['frequency']);
        $data['end_date'] ??= $frequency->endDateFrom(Carbon::parse($data['start_date']))->toDateString();

        $period = $request->user()->budgetPeriods()->create($data);

        return response()->json([
            'success' => true,
            'message' => 'Budget period created successfully.',
            'data' => new BudgetPeriodResource($period->fresh()),
        ], 201);
    }

    #[Endpoint('Get budget period', 'Devuelve un periodo con sus items y el resumen de valores presupuestados vs reales.')]
    #[Response(status: 200, content: [
        'success' => true,
        'message' => 'Budget period retrieved successfully.',
        'data' => self::PERIOD_EXAMPLE + ['summary' => self::SUMMARY_EXAMPLE, 'items' => [self::ITEM_EXAMPLE]],
    ])]
    #[Response(status: 404, content: [
        'success' => false,
        'message' => 'Resource not found.',
        'data' => null,
    ], description: 'El periodo no existe o no pertenece al usuario autenticado.')]
    public function show(Request $request, int $budgetPeriod)
    {
        $period = $request->user()->budgetPeriods()->findOrFail($budgetPeriod);

        return response()->json([
            'success' => true,
            'message' => 'Budget period retrieved successfully.',
            'data' => new BudgetPeriodResource($this->loadItems($period)),
        ]);
    }

    #[Endpoint('Update budget period', 'Actualiza el nombre o las fechas del periodo. No modifica sus items.')]
    #[Response(status: 200, content: [
        'success' => true,
        'message' => 'Budget period updated successfully.',
        'data' => self::PERIOD_EXAMPLE,
    ])]
    #[Response(status: 404, content: [
        'success' => false,
        'message' => 'Resource not found.',
        'data' => null,
    ], description: 'El periodo no existe o no pertenece al usuario autenticado.')]
    #[Response(status: 422, content: [
        'success' => false,
        'message' => 'The end date must be after or equal to the start date.',
        'data' => null,
    ], description: 'Error de validación (incluye end_date anterior a start_date).')]
    public function update(UpdateBudgetPeriodRequest $request, int $budgetPeriod)
    {
        $period = $request->user()->budgetPeriods()->findOrFail($budgetPeriod);
        $data = $request->validated();

        $startDate = Carbon::parse($data['start_date'] ?? $period->start_date);
        $endDate = Carbon::parse($data['end_date'] ?? $period->end_date);

        if ($endDate->lt($startDate)) {
            return response()->json([
                'success' => false,
                'message' => 'The end date must be after or equal to the start date.',
                'data' => null,
            ], 422);
        }

        $period->update($data);

        return response()->json([
            'success' => true,
            'message' => 'Budget period updated successfully.',
            'data' => new BudgetPeriodResource($period->fresh()),
        ]);
    }

    #[Endpoint('Delete budget period', 'Elimina el periodo, sus items y los movimientos generados por ellos, dentro de una única transacción.')]
    #[Response(status: 200, content: [
        'success' => true,
        'message' => 'Budget period deleted successfully.',
        'data' => null,
    ])]
    #[Response(status: 404, content: [
        'success' => false,
        'message' => 'Resource not found.',
        'data' => null,
    ], description: 'El periodo no existe o no pertenece al usuario autenticado.')]
    public function destroy(Request $request, int $budgetPeriod)
    {
        $period = $request->user()->budgetPeriods()->findOrFail($budgetPeriod);

        DB::transaction(function () use ($period) {
            Movements::whereIn('budget_item_id', $period->items()->select('id'))->delete();
            $period->items()->delete();
            $period->delete();
        });

        return response()->json([
            'success' => true,
            'message' => 'Budget period deleted successfully.',
            'data' => null,
        ]);
    }

    #[Endpoint('Duplicate budget period', 'Crea un nuevo periodo con la misma frecuencia copiando los items con su valor presupuestado y sin valor real. Si se envía start_date, el periodo usa ese rango (end_date opcional, si no se calcula según la frecuencia) y todos los items quedan con start_date como fecha de pago. Si se omite, inicia el día después de que termina el actual y las fechas de pago se desplazan un mes (mensual) o los días del periodo (quincenal).')]
    #[Response(status: 201, content: [
        'success' => true,
        'message' => 'Budget period duplicated successfully.',
        'data' => [
            'id' => 2,
            'name' => 'Noviembre 2026',
            'frequency' => 'monthly',
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-30',
            'summary' => self::SUMMARY_EXAMPLE,
            'items' => [],
            'created_at' => '2026-10-31T10:00:00.000000Z',
            'updated_at' => '2026-10-31T10:00:00.000000Z',
        ],
    ])]
    #[Response(status: 404, content: [
        'success' => false,
        'message' => 'Resource not found.',
        'data' => null,
    ], description: 'El periodo no existe o no pertenece al usuario autenticado.')]
    public function duplicate(DuplicateBudgetPeriodRequest $request, int $budgetPeriod)
    {
        $user = $request->user();
        $period = $user->budgetPeriods()->with('items.goal')->findOrFail($budgetPeriod);
        $data = $request->validated();

        $customRange = isset($data['start_date']);
        $startDate = $customRange
            ? Carbon::parse($data['start_date'])->startOfDay()
            : $period->end_date->copy()->addDay();
        $endDate = isset($data['end_date'])
            ? Carbon::parse($data['end_date'])->startOfDay()
            : $period->frequency->endDateFrom($startDate);
        $offsetDays = (int) $period->start_date->diffInDays($startDate);

        $items = $period->items;
        if ($data['only_fixed'] ?? false) {
            $items = $items->where('nature', BudgetNature::FIXED);
        }

        $newPeriod = DB::transaction(function () use ($user, $period, $data, $customRange, $startDate, $endDate, $offsetDays, $items) {
            $newPeriod = $user->budgetPeriods()->create([
                'name' => $data['name'] ?? $period->name,
                'frequency' => $period->frequency,
                'start_date' => $startDate->toDateString(),
                'end_date' => $endDate->toDateString(),
            ]);

            foreach ($items as $item) {
                // Con un rango elegido, todos los items arrancan en la fecha de inicio.
                $dueDate = $customRange ? $startDate->copy() : ($period->frequency === BudgetFrequency::MONTHLY
                    ? $item->due_date->copy()->addMonthNoOverflow()
                    : $item->due_date->copy()->addDays($offsetDays));

                $newPeriod->items()->create([
                    'user_id' => $user->id,
                    'category_id' => $item->category_id,
                    'account_id' => $item->account_id,
                    'goal_id' => $item->goal?->is_active ? $item->goal_id : null,
                    'description' => $item->description,
                    'type' => $item->type,
                    'nature' => $item->nature,
                    'planned_amount' => $item->planned_amount,
                    'due_date' => $dueDate->max($startDate)->min($endDate)->toDateString(),
                ]);
            }

            return $newPeriod;
        });

        return response()->json([
            'success' => true,
            'message' => 'Budget period duplicated successfully.',
            'data' => new BudgetPeriodResource($this->loadItems($newPeriod)),
        ], 201);
    }

    private function loadItems($period)
    {
        return $period->load(['items' => fn ($query) => $query->orderBy('due_date')->with('movement')]);
    }
}
