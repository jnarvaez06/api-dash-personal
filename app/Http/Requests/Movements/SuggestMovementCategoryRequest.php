<?php

namespace App\Http\Requests\Movements;

use App\Enums\MovementType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SuggestMovementCategoryRequest extends FormRequest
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
            'description' => 'required|string|min:3|max:255',
            'type' => ['required', Rule::enum(MovementType::class)],
        ];
    }

    /**
     * Get the descriptions/examples of the query parameters for API docs.
     *
     * @return array<string, array<string, mixed>>
     */
    public function queryParameters(): array
    {
        return [
            'description' => ['description' => 'Descripción escrita hasta ahora (mínimo 3 caracteres).', 'example' => 'Éxito Laureles'],
            'type' => ['description' => 'Tipo del movimiento: `income`, `expense` o `investment`.', 'example' => 'expense'],
        ];
    }
}
