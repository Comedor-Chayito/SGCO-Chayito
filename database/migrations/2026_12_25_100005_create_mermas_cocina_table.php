<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Crea la merma diaria de cocina: porciones que sobraron de cada platillo al cierre.
     * Es solo un dato para reportes; no devuelve nada al inventario. Un registro por
     * platillo y día, que cocina puede corregir.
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
        Schema::create('mermas_cocina', function (Blueprint $table) {
            $table->id();
            $table->foreignId('platillo_id')->constrained('platillos')->restrictOnDelete();
            $table->foreignId('usuario_id')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('porciones');
            $table->date('fecha');
            $table->timestamps();

            $table->unique(['fecha', 'platillo_id']);
        });
    }

    /**
     * Elimina la merma diaria de cocina.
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
        Schema::dropIfExists('mermas_cocina');
    }
};
