<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Permite varias aperturas por día: cada cajera abre su propio turno
     * (ej. 8:00–12:00 y 12:00–17:00). La fecha queda indexada para las consultas del día.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-002 / US-POS-04
     *
     * @return void
     */
    public function up(): void
    {
        Schema::table('aperturas_caja', function (Blueprint $table) {
            $table->dropUnique(['fecha']);
            $table->index('fecha');
        });
    }

    /**
     * Restituye la apertura única por día. Falla si ya hay días con más de un turno.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-002 / US-POS-04
     *
     * @return void
     */
    public function down(): void
    {
        Schema::table('aperturas_caja', function (Blueprint $table) {
            $table->dropIndex(['fecha']);
            $table->unique('fecha');
        });
    }
};
