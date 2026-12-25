<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Liga cada cierre al turno (apertura) que cierra y marca cuál fue el último del día.
     * Un turno se cierra una sola vez (UNIQUE en apertura_caja_id); un día puede tener varios.
     * Los cierres anteriores eran uno por día: se ligan a la apertura de su fecha y quedan
     * como cierre del día.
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
        Schema::table('cierres_caja', function (Blueprint $table) {
            $table->foreignId('apertura_caja_id')
                ->nullable()
                ->after('usuario_id')
                ->unique()
                ->constrained('aperturas_caja')
                ->restrictOnDelete();
            $table->boolean('es_cierre_dia')->default(false)->after('fecha');
            $table->dropUnique(['fecha']);
            $table->index('fecha');
        });

        DB::table('cierres_caja')->orderBy('id')->each(function ($cierre) {
            DB::table('cierres_caja')
                ->where('id', $cierre->id)
                ->update([
                    'apertura_caja_id' => DB::table('aperturas_caja')->where('fecha', $cierre->fecha)->value('id'),
                    'es_cierre_dia' => true,
                ]);
        });
    }

    /**
     * Quita el vínculo con el turno y restituye el cierre único por día.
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
        Schema::table('cierres_caja', function (Blueprint $table) {
            $table->dropIndex(['fecha']);
            $table->unique('fecha');
            $table->dropColumn('es_cierre_dia');
            $table->dropConstrainedForeignId('apertura_caja_id');
        });
    }
};
