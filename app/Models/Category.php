<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Factories\HasFactory;

#[Fillable([
    'name',
    'is_active',
    'icon',
    'color',
])]

class Category extends Model
{
    use HasFactory;

    // Claves de iconos y colores; el frontend define el SVG y los tonos de cada una.
    public const ICONS = [
        'utensils', 'lightbulb', 'car', 'motorcycle', 'cart', 'heart',
        'briefcase', 'home', 'graduation', 'paw', 'gamepad', 'shirt',
        'plane', 'gift', 'repeat', 'piggy-bank', 'trending-up', 'credit-card',
        'phone', 'wifi', 'fuel', 'dumbbell', 'baby', 'coffee', 'wrench', 'tag',
        'receipt', 'shapes',
    ];

    public const COLORS = [
        'pink', 'red', 'coral', 'peach', 'orange',
        'amber', 'ochre', 'lime', 'mint', 'teal',
        'sky', 'blue', 'lavender', 'lilac', 'gray',
    ];

    public const DEFAULTS = [
        ['name' => 'Comida', 'icon' => 'utensils', 'color' => 'peach'],
        ['name' => 'Servicios', 'icon' => 'lightbulb', 'color' => 'amber'],
        ['name' => 'Transporte', 'icon' => 'car', 'color' => 'sky'],
        ['name' => 'Mercado', 'icon' => 'cart', 'color' => 'mint'],
        ['name' => 'Salud', 'icon' => 'heart', 'color' => 'pink'],
        ['name' => 'Salario', 'icon' => 'briefcase', 'color' => 'lime'],
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
    
    public function movements(): HasMany
    {
        return $this->hasMany(Movements::class);
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }
}
