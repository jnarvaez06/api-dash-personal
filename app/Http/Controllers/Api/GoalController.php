<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Goals\StoreGoalRequest;
use App\Http\Requests\Goals\UpdateGoalRequest;
use App\Http\Resources\GoalResource;
use App\Models\Goal;
use Illuminate\Http\Request;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\Response;

#[Group('Goals', 'Metas de ahorro del usuario autenticado, con rendimiento estimado opcional. Los aportes y retiros se registran como movimientos con goal_id.')]
class GoalController extends Controller
{
    private const GOAL_EXAMPLE = [
        'id' => 1,
        'description' => 'Viaje a Japón',
        'target_amount' => '10000000.00',
        'annual_rate' => '10.00',
        'yield_frequency' => 'daily',
        'initial_balance' => '500000.00',
        'initial_date' => '2026-12-01',
        'is_active' => true,
        'contributed' => '3500000.00',
        'withdrawn' => '0.00',
        'saved' => '4000000.00',
        'estimated_yield' => '120000.00',
        'pending_yield' => '0.00',
        'total' => '4120000.00',
        'progress' => 41.2,
        'created_at' => '2026-12-01T10:00:00.000000Z',
        'updated_at' => '2026-12-01T10:00:00.000000Z',
    ];

    private const NOT_FOUND = [
        'success' => false,
        'message' => 'Resource not found.',
        'data' => null,
    ];

    private const INVALID = [
        'success' => false,
        'message' => 'The given data was invalid.',
        'data' => null,
        'errors' => ['yield_frequency' => ['The yield frequency field is required when annual rate is present.']],
    ];

    #[Endpoint('List goals', 'Metas del usuario autenticado, paginadas de a 15: primero las activas, más recientes primero. Los rendimientos son estimados a la fecha actual.')]
    #[Response(status: 200, content: [
        'success' => true,
        'message' => 'Goals retrieved successfully.',
        'data' => [
            'data' => [self::GOAL_EXAMPLE],
            'links' => ['first' => 'http://dashpersonal.test/api/goals?page=1', 'last' => 'http://dashpersonal.test/api/goals?page=1', 'prev' => null, 'next' => null],
            'meta' => ['current_page' => 1, 'from' => 1, 'last_page' => 1, 'path' => 'http://dashpersonal.test/api/goals', 'per_page' => 15, 'to' => 1, 'total' => 1],
        ],
    ])]
    public function index(Request $request)
    {
        $goals = $request->user()
            ->goals()
            ->with('movements')
            ->orderByDesc('is_active')
            ->latest()
            ->orderByDesc('id')
            ->paginate(15);

        return response()->json([
            'success' => true,
            'message' => 'Goals retrieved successfully.',
            'data' => GoalResource::collection($goals)->response()->getData(true),
        ]);
    }

    #[Endpoint('Create goal', 'Crea una meta. El interés EA es opcional; el saldo inicial no se descuenta de ninguna cuenta.')]
    #[Response(status: 201, content: [
        'success' => true,
        'message' => 'Goal created successfully.',
        'data' => self::GOAL_EXAMPLE,
    ])]
    #[Response(status: 422, content: self::INVALID, description: 'Error de validación.')]
    public function store(StoreGoalRequest $request)
    {
        $goal = $request->user()->goals()->create($this->normalize($request->validated()) + [
            'initial_date' => Goal::today(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Goal created successfully.',
            'data' => new GoalResource($goal->fresh()),
        ], 201);
    }

    #[Endpoint('Get goal', 'Devuelve una meta del usuario autenticado por id.')]
    #[Response(status: 200, content: [
        'success' => true,
        'message' => 'Goal retrieved successfully.',
        'data' => self::GOAL_EXAMPLE,
    ])]
    #[Response(status: 404, content: self::NOT_FOUND, description: 'La meta no existe o no pertenece al usuario autenticado.')]
    public function show(Request $request, int $goal)
    {
        return response()->json([
            'success' => true,
            'message' => 'Goal retrieved successfully.',
            'data' => new GoalResource($request->user()->goals()->findOrFail($goal)),
        ]);
    }

    #[Endpoint('Update goal', 'Actualiza una meta. Todos los campos son opcionales. Cambiar la tasa o el corte recalcula todo el rendimiento; enviar annual_rate en null lo quita.')]
    #[Response(status: 200, content: [
        'success' => true,
        'message' => 'Goal updated successfully.',
        'data' => self::GOAL_EXAMPLE,
    ])]
    #[Response(status: 404, content: self::NOT_FOUND, description: 'La meta no existe o no pertenece al usuario autenticado.')]
    #[Response(status: 422, content: self::INVALID, description: 'Error de validación.')]
    public function update(UpdateGoalRequest $request, int $goal)
    {
        $goal = $request->user()->goals()->findOrFail($goal);

        $goal->update($this->normalize($request->validated()));

        return response()->json([
            'success' => true,
            'message' => 'Goal updated successfully.',
            'data' => new GoalResource($goal->fresh()),
        ]);
    }

    #[Endpoint('Delete goal', 'Archiva la meta (soft-disable: pone `is_active` en `false`), no la elimina de la base de datos ni toca sus movimientos.')]
    #[Response(status: 200, content: [
        'success' => true,
        'message' => 'Goal deleted successfully.',
        'data' => null,
    ])]
    #[Response(status: 404, content: self::NOT_FOUND, description: 'La meta no existe o no pertenece al usuario autenticado.')]
    public function destroy(Request $request, int $goal)
    {
        $request->user()->goals()->findOrFail($goal)->update(['is_active' => false]);

        return response()->json([
            'success' => true,
            'message' => 'Goal deleted successfully.',
            'data' => null,
        ]);
    }

    /**
     * Sin tasa no hay corte de rendimientos.
     */
    private function normalize(array $data): array
    {
        if (array_key_exists('annual_rate', $data) && $data['annual_rate'] === null) {
            $data['yield_frequency'] = null;
        }

        return $data;
    }
}
