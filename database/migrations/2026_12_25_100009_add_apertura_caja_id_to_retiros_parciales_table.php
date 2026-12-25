<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Liga cada retiro parcial al turno de caja del que salió el efectivo, para que
     * el cuadre de cada cajera reste solo sus retiros.
     * Los registros anteriores se ligan a la apertura de su día, que era única.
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
        Schema::table('retiros_parciales', function (Blueprint $table) {
            $table->foreignId('apertura_caja_id')
                ->nullable()
                ->after('usuario_id')
                ->constrained('aperturas_caja')
                ->restrictOnDelete();
        });

        DB::table('aperturas_caja')->orderBy('id')->each(function ($apertura) {
            DB::table('retiros_parciales')
                ->whereDate('created_at', $apertura->fecha)
                ->whereNull('apertura_caja_id')
                ->update(['apertura_caja_id' => $apertura->id]);
        });
    }

    /**
     * Quita el vínculo con el turno de caja.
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
        Schema::table('retiros_parciales', function (Blueprint $table) {
            $table->dropConstrainedForeignId('apertura_caja_id');
        });
    }
};
