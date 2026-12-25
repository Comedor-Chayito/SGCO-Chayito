<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Platillo extends Model
{
    protected $fillable = [
        'nombre',
        'descripcion',
        'precio_unitario',
        'categoria_platillo_id',
        'disponible',
    ];

    protected $casts = [
        'precio_unitario' => 'decimal:2',
        'disponible' => 'boolean',
    ];

    /**
     * Obtiene los detalles de comanda donde se ha vendido este platillo.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-09-17
     *
     * @módulo POS – RF-POS-001
     *
     * @return HasMany<ComandaDetalle>
     */
    public function comandaDetalles(): HasMany
    {
        return $this->hasMany(ComandaDetalle::class);
    }

    /**
     * Obtiene los renglones de receta (insumos y porción base) de este platillo.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-10-10
     *
     * @módulo Inventario – RF-INV-003
     *
     * @return HasMany<Receta>
     */
    public function recetas(): HasMany
    {
        return $this->hasMany(Receta::class);
    }

    /**
     * Categoría del platillo; su sección decide dónde aparece en el POS.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Administración – US-ADM-03
     *
     * @return BelongsTo<CategoriaPlatillo, $this>
     */
    public function categoria(): BelongsTo
    {
        return $this->belongsTo(CategoriaPlatillo::class, 'categoria_platillo_id');
    }
}
