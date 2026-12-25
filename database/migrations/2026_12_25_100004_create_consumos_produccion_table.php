<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Crea el detalle de insumos que consumió cada lote, en la unidad de bodega del insumo,
     * para trazar qué se descontó del inventario de Cocina.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Inventario – RF-INV-003
     *
     * @return void
     */
    public function up(): void
    {
        Schema::create('consumos_produccion', function (Blueprint $table) {
            $table->id();
            $table->foreignId('produccion_cocina_id')->constrained('producciones_cocina')->restrictOnDelete();
            $table->foreignId('insumo_id')->constrained('insumos')->restrictOnDelete();
            $table->decimal('cantidad', 14, 6);
            $table->timestamps();

            $table->unique(['produccion_cocina_id', 'insumo_id']);
        });
    }

    /**
     * Elimina el detalle de consumos de producción.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Inventario – RF-INV-003
     *
     * @return void
     */
    public function down(): void
    {
        Schema::dropIfExists('consumos_produccion');
    }
};
