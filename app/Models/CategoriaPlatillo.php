<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CategoriaPlatillo extends Model
{
    /** Secciones del POS donde puede aparecer una categoría. */
    public const SECCIONES = ['bandeja', 'carta', 'bebida'];

    protected $table = 'categorias_platillo';

    protected $fillable = [
        'nombre',
        'seccion',
        'orden',
        'activa',
    ];

    protected $casts = [
        'orden' => 'integer',
        'activa' => 'boolean',
    ];

    /**
     * Platillos clasificados en esta categoría.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Administración – US-ADM-03
     *
     * @return HasMany<Platillo, $this>
     */
    public function platillos(): HasMany
    {
        return $this->hasMany(Platillo::class);
    }
}
