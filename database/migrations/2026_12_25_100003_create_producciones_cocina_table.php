<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Crea los lotes que cocina prepara del menú del día; cada lote descuenta insumos
     * del inventario operativo de Cocina. Puede haber varios lotes por platillo al día.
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
        Schema::create('producciones_cocina', function (Blueprint $table) {
            $table->id();
            $table->foreignId('platillo_id')->constrained('platillos')->restrictOnDelete();
            $table->foreignId('usuario_id')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('porciones');
            $table->date('fecha');
            $table->timestamps();

            $table->index(['fecha', 'platillo_id']);
        });
    }

    /**
     * Elimina los lotes de producción de cocina.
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
        Schema::dropIfExists('producciones_cocina');
    }
};
