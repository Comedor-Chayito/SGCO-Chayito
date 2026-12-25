<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Crea el catálogo de categorías de platillo con las cinco iniciales del comedor a la vista.
     * La sección decide dónde aparece en el POS: armar bandeja, a la carta o bebidas.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Administración – US-ADM-03
     *
     * @return void
     */
    public function up(): void
    {
        Schema::create('categorias_platillo', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 60)->unique();
            $table->enum('seccion', ['bandeja', 'carta', 'bebida']);
            $table->unsignedSmallInteger('orden')->default(0);
            $table->boolean('activa')->default(true);
            $table->timestamps();
        });

        $iniciales = [
            ['nombre' => 'Proteína', 'seccion' => 'bandeja', 'orden' => 1],
            ['nombre' => 'Base', 'seccion' => 'bandeja', 'orden' => 2],
            ['nombre' => 'Guarnición', 'seccion' => 'bandeja', 'orden' => 3],
            ['nombre' => 'A la carta', 'seccion' => 'carta', 'orden' => 4],
            ['nombre' => 'Bebida', 'seccion' => 'bebida', 'orden' => 5],
        ];

        $ahora = now();

        foreach ($iniciales as $categoria) {
            DB::table('categorias_platillo')->insert(
                $categoria + ['activa' => true, 'created_at' => $ahora, 'updated_at' => $ahora]
            );
        }
    }

    /**
     * Elimina el catálogo de categorías de platillo.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Administración – US-ADM-03
     *
     * @return void
     */
    public function down(): void
    {
        Schema::dropIfExists('categorias_platillo');
    }
};
