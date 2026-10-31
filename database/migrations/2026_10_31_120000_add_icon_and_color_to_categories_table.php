<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Icono y color de las categorías por defecto. Se copia aquí (en vez de
     * usar Category::DEFAULTS) para que la migración no cambie si el modelo cambia.
     */
    private const DEFAULTS = [
        'Comida' => ['icon' => 'utensils', 'color' => 'peach'],
        'Servicios' => ['icon' => 'lightbulb', 'color' => 'amber'],
        'Transporte' => ['icon' => 'car', 'color' => 'sky'],
        'Mercado' => ['icon' => 'cart', 'color' => 'mint'],
        'Salud' => ['icon' => 'heart', 'color' => 'pink'],
        'Salario' => ['icon' => 'briefcase', 'color' => 'lime'],
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->string('icon', 30)->nullable()->after('name');
            $table->string('color', 20)->nullable()->after('icon');
        });

        foreach (self::DEFAULTS as $name => $style) {
            DB::table('categories')
                ->where('name', $name)
                ->whereNull('icon')
                ->whereNull('color')
                ->update($style);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->dropColumn(['icon', 'color']);
        });
    }
};
