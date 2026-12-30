<?php

namespace App\Http\Controllers\Api;

use App\Enums\MovementType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Movements\IndexMovementRequest;
use App\Http\Requests\Movements\StoreMovementRequest;
use App\Http\Requests\Movements\SuggestMovementCategoryRequest;
use App\Http\Requests\Movements\UpdateMovementRequest;
use App\Http\Resources\MovementResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\Response;

#[Group('Movements', 'CRUD de movimientos (ingresos, gastos e inversiones) del usuario autenticado.')]
class MovementController extends Controller
{
    #[Endpoint('List movements', 'Movimientos del usuario autenticado, paginados de a 15, más recientes primero por fecha. Se pueden filtrar por rango de fechas, cuenta, categoría y meta.')]
    #[Response(status: 200, content: [
        'success' => true,
        'message' => 'Movements retrieved successfully.',
        'data' => [
            'data' => [[
                'id' => 1,
                'account_id' => 1,
                'category_id' => 1,
                'transfer_id' => null,
                'budget_item_id' => null,
                'goal_id' => null,
                'description' => 'Compra en el supermercado',
                'amount' => '150000.00',
                'date' => '2026-08-20',
                'type' => 'expense',
                'is_transfer' => false,
                'created_at' => '2026-08-20T10:00:00.000000Z',
                'updated_at' => '2026-08-20T10:00:00.000000Z',
            ]],
            'links' => [
                'first' => 'http://dashpersonal.test/api/movements?page=1',
                'last' => 'http://dashpersonal.test/api/movements?page=1',
                'prev' => null,
                'next' => null,
            ],
            'meta' => [
                'current_page' => 1,
                'from' => 1,
                'last_page' => 1,
                'links' => [
                    ['url' => null, 'label' => '&laquo; Previous', 'page' => null, 'active' => false],
                    ['url' => 'http://dashpersonal.test/api/movements?page=1', 'label' => '1', 'page' => 1, 'active' => true],
                    ['url' => null, 'label' => 'Next &raquo;', 'page' => null, 'active' => false],
                ],
                'path' => 'http://dashpersonal.test/api/movements',
                'per_page' => 15,
                'to' => 1,
                'total' => 1,
            ],
        ],
    ])]
    public function index(IndexMovementRequest $request)
    {
        $filters = $request->validated();

        $movements = $request->user()
            ->movements()
            ->when($filters['date_from'] ?? null, fn ($query, $date) => $query->whereDate('date', '>=', $date))
            ->when($filters['date_to'] ?? null, fn ($query, $date) => $query->whereDate('date', '<=', $date))
            ->when($filters['account_id'] ?? null, fn ($query, $id) => $query->where('account_id', $id))
            ->when($filters['category_id'] ?? null, fn ($query, $id) => $query->where('category_id', $id))
            ->when($filters['goal_id'] ?? null, fn ($query, $id) => $query->where('goal_id', $id))
            ->latest('date')
            ->paginate(15)
            ->withQueryString();

        return response()->json([
            'success' => true,
            'message' => 'Movements retrieved successfully.',
            'data' => MovementResource::collection($movements)->response()->getData(true),
        ]);
    }

    #[Endpoint('Suggest category', 'Sugiere la categoría para un movimiento nuevo según los movimientos anteriores del mismo tipo con descripción parecida (sin distinguir mayúsculas ni tildes). Devuelve `data: null` si no hay sugerencia.')]
    #[Response(status: 200, content: [
        'success' => true,
        'message' => 'Category suggestion retrieved successfully.',
        'data' => ['category_id' => 4],
    ])]
    #[Response(status: 422, content: [
        'success' => false,
        'message' => 'The given data was invalid.',
        'data' => null,
        'errors' => ['description' => ['The description field must be at least 3 characters.']],
    ])]
    public function suggestCategory(SuggestMovementCategoryRequest $request)
    {
        $recent = $request->user()
            ->movements()
            ->where('type', $request->type)
            ->where('is_transfer', false)
            ->whereHas('category', fn ($query) => $query->where('is_active', true))
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->limit(500)
            ->get(['category_id', 'description']);

        $categoryId = $this->suggestCategoryId($recent, $request->description);

        return response()->json([
            'success' => true,
            'message' => 'Category suggestion retrieved successfully.',
            'data' => $categoryId ? ['category_id' => $categoryId] : null,
        ]);
    }

    /**
     * Movimientos ordenados del más reciente al más antiguo: gana la coincidencia exacta
     * más reciente; si no hay, la categoría que más se repite entre los que comparten
     * alguna palabra (empate: la más reciente).
     */
    private function suggestCategoryId(Collection $movements, string $description): ?int
    {
        $normalized = $this->normalizeDescription($description);
        $words = $this->descriptionWords($normalized);

        $exact = $movements->first(fn ($movement) => $this->normalizeDescription($movement->description) === $normalized);
        if ($exact) {
            return $exact->category_id;
        }

        $counts = [];
        foreach ($movements as $movement) {
            $shared = array_intersect($words, $this->descriptionWords($this->normalizeDescription($movement->description)));
            if ($shared) {
                // El primer registro de cada categoría es el más reciente, así arsort conserva ese orden en empates.
                $counts[$movement->category_id] = ($counts[$movement->category_id] ?? 0) + 1;
            }
        }

        if (! $counts) {
            return null;
        }

        arsort($counts);

        return array_key_first($counts);
    }

    private function normalizeDescription(?string $description): string
    {
        return trim(preg_replace('/\s+/', ' ', Str::lower(Str::ascii($description ?? ''))));
    }

    /**
     * @return array<int, string>
     */
    private function descriptionWords(string $normalized): array
    {
        return array_values(array_filter(
            preg_split('/[^a-z0-9]+/', $normalized),
            fn (string $word) => strlen($word) >= 3,
        ));
    }

    #[Endpoint('Create movement', 'Crea un nuevo movimiento para el usuario autenticado, asociado a una categoría propia. Con goal_id registra un aporte (expense) o retiro (income) de una meta.')]
    #[Response(status: 200, content: [
        'success' => true,
        'message' => 'Movement created successfully.',
        'data' => [
            'id' => 1,
            'account_id' => 1,
            'category_id' => 1,
            'transfer_id' => null,
            'budget_item_id' => null,
            'goal_id' => null,
            'description' => 'Compra en el supermercado',
            'amount' => '150000.00',
            'date' => '2026-08-20',
            'type' => 'expense',
            'is_transfer' => false,
            'created_at' => '2026-08-20T10:00:00.000000Z',
            'updated_at' => '2026-08-20T10:00:00.000000Z',
        ],
    ])]
    #[Response(status: 422, content: [
        'success' => false,
        'message' => 'The given data was invalid.',
        'data' => null,
        'errors' => ['category_id' => ['The selected category id is invalid.']],
    ], description: 'Error de validación (incluye usar una cuenta o categoría que no pertenece al usuario).')]
    public function store(StoreMovementRequest $request)
    {
        $data = $request->validated();
        $goalId = $data['goal_id'] ?? null;

        if ($goalId && ($error = $this->withdrawalExceedsGoal($request->user(), $data))) {
            return $error;
        }

        $movement = $request->user()->movements()->create($data + ['is_transfer' => $goalId !== null]);

        return response()->json([
            'success' => true,
            'message' => 'Movement created successfully.',
            'data' => new MovementResource($movement->fresh()),
        ]);
    }

    #[Endpoint('Get movement', 'Devuelve un movimiento del usuario autenticado por id.')]
    #[Response(status: 200, content: [
        'success' => true,
        'message' => 'Movement retrieved successfully.',
        'data' => [
            'id' => 1,
            'account_id' => 1,
            'category_id' => 1,
            'transfer_id' => null,
            'budget_item_id' => null,
            'goal_id' => null,
            'description' => 'Compra en el supermercado',
            'amount' => '150000.00',
            'date' => '2026-08-20',
            'type' => 'expense',
            'is_transfer' => false,
            'created_at' => '2026-08-20T10:00:00.000000Z',
            'updated_at' => '2026-08-20T10:00:00.000000Z',
        ],
    ])]
    #[Response(status: 404, content: [
        'success' => false,
        'message' => 'Resource not found.',
        'data' => null,
    ], description: 'El movimiento no existe o no pertenece al usuario autenticado.')]
    public function show(Request $request, int $movement)
    {
        $movement = $request->user()->movements()->findOrFail($movement);

        return response()->json([
            'success' => true,
            'message' => 'Movement retrieved successfully.',
            'data' => new MovementResource($movement),
        ]);
    }

    #[Endpoint('Update movement', 'Actualiza un movimiento del usuario autenticado. Todos los campos son opcionales.')]
    #[Response(status: 200, content: [
        'success' => true,
        'message' => 'Movement updated successfully.',
        'data' => [
            'id' => 1,
            'account_id' => 1,
            'category_id' => 1,
            'transfer_id' => null,
            'budget_item_id' => null,
            'goal_id' => null,
            'description' => 'Compra en el supermercado (actualizada)',
            'amount' => '160000.00',
            'date' => '2026-08-20',
            'type' => 'expense',
            'is_transfer' => false,
            'created_at' => '2026-08-20T10:00:00.000000Z',
            'updated_at' => '2026-08-21T09:30:00.000000Z',
        ],
    ])]
    #[Response(status: 404, content: [
        'success' => false,
        'message' => 'Resource not found.',
        'data' => null,
    ], description: 'El movimiento no existe o no pertenece al usuario autenticado.')]
    #[Response(status: 409, content: [
        'success' => false,
        'message' => 'Transfer movements cannot be modified directly.',
        'data' => null,
    ], description: 'El movimiento fue creado por una transferencia (is_transfer=true) o por un item de presupuesto (budget_item_id) y no puede editarse por este endpoint.')]
    #[Response(status: 422, content: [
        'success' => false,
        'message' => 'The given data was invalid.',
        'data' => null,
        'errors' => ['amount' => ['The amount field must be a number.']],
    ], description: 'Error de validación.')]
    public function update(UpdateMovementRequest $request, int $movement)
    {
        $movement = $request->user()->movements()->findOrFail($movement);

        if ($movement->is_transfer && ! $movement->goal_id) {
            return response()->json([
                'success' => false,
                'message' => 'Transfer movements cannot be modified directly.',
                'data' => null,
            ], 409);
        }

        if ($movement->budget_item_id) {
            return response()->json([
                'success' => false,
                'message' => 'Budget movements must be managed from their budget item.',
                'data' => null,
            ], 409);
        }

        $data = $request->validated();

        if ($movement->goal_id) {
            $next = $data + ['goal_id' => $movement->goal_id, 'type' => $movement->type->value, 'amount' => $movement->amount];

            if ($error = $this->withdrawalExceedsGoal($request->user(), $next, $movement->id)) {
                return $error;
            }
        }

        $movement->update($data);

        return response()->json([
            'success' => true,
            'message' => 'Movement updated successfully.',
            'data' => new MovementResource($movement->fresh()),
        ]);
    }

    #[Endpoint('Delete movement', 'Elimina definitivamente el movimiento. A diferencia de Accounts/Categories, no hay soft-disable: los movimientos no tienen columna `is_active`.')]
    #[Response(status: 200, content: [
        'success' => true,
        'message' => 'Movement deleted successfully.',
        'data' => null,
    ])]
    #[Response(status: 404, content: [
        'success' => false,
        'message' => 'Resource not found.',
        'data' => null,
    ], description: 'El movimiento no existe o no pertenece al usuario autenticado.')]
    #[Response(status: 409, content: [
        'success' => false,
        'message' => 'Transfer movements cannot be deleted directly.',
        'data' => null,
    ], description: 'El movimiento fue creado por una transferencia (is_transfer=true) o por un item de presupuesto (budget_item_id) y no puede borrarse por este endpoint.')]
    public function destroy(Request $request, int $movement)
    {
        $movement = $request->user()->movements()->findOrFail($movement);

        if ($movement->is_transfer && ! $movement->goal_id) {
            return response()->json([
                'success' => false,
                'message' => 'Transfer movements cannot be deleted directly.',
                'data' => null,
            ], 409);
        }

        if ($movement->budget_item_id) {
            return response()->json([
                'success' => false,
                'message' => 'Budget movements must be managed from their budget item.',
                'data' => null,
            ], 409);
        }

        $movement->delete();

        return response()->json([
            'success' => true,
            'message' => 'Movement deleted successfully.',
            'data' => null,
        ]);
    }

    /**
     * Un retiro no puede superar el total actual de la meta (sin contar el movimiento que se edita).
     */
    private function withdrawalExceedsGoal(User $user, array $data, ?int $exceptMovementId = null): ?JsonResponse
    {
        if ($data['type'] !== MovementType::INCOME->value) {
            return null;
        }

        $available = $user->goals()->findOrFail($data['goal_id'])->totals($exceptMovementId)['total'];

        if (round((float) $data['amount'], 2) <= $available) {
            return null;
        }

        return response()->json([
            'success' => false,
            'message' => 'The given data was invalid.',
            'data' => null,
            'errors' => ['amount' => ['The withdrawal exceeds the available goal balance.']],
        ], 422);
    }
}
