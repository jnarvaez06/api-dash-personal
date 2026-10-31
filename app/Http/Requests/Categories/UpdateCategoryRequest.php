<?php

namespace App\Http\Requests\Categories;

use App\Models\Category;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCategoryRequest extends FormRequest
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
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
            'icon' => ['sometimes', 'nullable', Rule::in(Category::ICONS)],
            'color' => ['sometimes', 'nullable', Rule::in(Category::COLORS)],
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
            'name' => ['description' => 'Nombre de la categoría. Opcional.', 'example' => 'Alimentación'],
            'is_active' => ['description' => 'Si la categoría está activa. Opcional.', 'example' => true],
            'icon' => ['description' => 'Clave del icono, o `null` para quitarlo. Opcional. Uno de: '.implode(', ', Category::ICONS).'.', 'example' => 'cart'],
            'color' => ['description' => 'Clave del color pastel, o `null` para quitarlo. Opcional. Uno de: '.implode(', ', Category::COLORS).'.', 'example' => 'mint'],
        ];
    }
}
