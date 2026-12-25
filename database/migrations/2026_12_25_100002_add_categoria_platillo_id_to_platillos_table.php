<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Palabras del nombre que ubican cada platillo existente en su categoría inicial.
     * Se revisan en este orden: "Sopa de res" es a la carta antes que proteína y
     * "Pupusas de frijol" es a la carta antes que base. Lo que no coincide es guarnición.
     */
    private const PALABRAS_POR_CATEGORIA = [
        'Bebida' => ['refresco', 'jugo', 'soda', 'agua', 'licuado', 'horchata', 'café', 'cafe', 'gaseosa'],
        'A la carta' => ['sopa', 'pupusa'],
        'Proteína' => ['carne', 'pollo', 'res', 'cerdo', 'pescado', 'bistec', 'tortita'],
        'Base' => ['arroz', 'casamiento', 'frijol', 'espagueti'],
    ];

    /**
     * Agrega la categoría a cada platillo y asigna una inicial a los existentes según su nombre.
     * El administrador puede corregirla después desde Configuración.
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
        Schema::table('platillos', function (Blueprint $table) {
            $table->foreignId('categoria_platillo_id')
                ->nullable()
                ->after('precio_unitario')
                ->constrained('categorias_platillo')
                ->restrictOnDelete();
        });

        $categorias = DB::table('categorias_platillo')->pluck('id', 'nombre');

        DB::table('platillos')->orderBy('id')->each(function ($platillo) use ($categorias) {
            DB::table('platillos')
                ->where('id', $platillo->id)
                ->update(['categoria_platillo_id' => $categorias[$this->categoriaPorNombre($platillo->nombre)]]);
        });
    }

    /**
     * Quita la categoría de los platillos.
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
        Schema::table('platillos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('categoria_platillo_id');
        });
    }

    /**
     * Devuelve el nombre de la categoría inicial que corresponde a un platillo por su nombre.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Administración – US-ADM-03
     *
     * @param  string  $nombre  Nombre del platillo.
     * @return string Nombre de la categoría.
     */
    private function categoriaPorNombre(string $nombre): string
    {
        $texto = mb_strtolower($nombre);

        foreach (self::PALABRAS_POR_CATEGORIA as $categoria => $palabras) {
            foreach ($palabras as $palabra) {
                // Palabra completa, admitiendo plural: "agua" no debe atrapar "aguacate"
                if (preg_match('/\b'.preg_quote($palabra, '/').'(s|es)?\b/u', $texto)) {
                    return $categoria;
                }
            }
        }

        return 'Guarnición';
    }
};
