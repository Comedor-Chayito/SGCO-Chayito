<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConsumoProduccion extends Model
{
    protected $table = 'consumos_produccion';

    protected $fillable = [
        'produccion_cocina_id',
        'insumo_id',
        'cantidad',
    ];

    protected $casts = [
        'cantidad' => 'decimal:6',
    ];

    /**
     * Insumo consumido, en su unidad de bodega.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Inventario – RF-INV-003
     *
     * @return BelongsTo<Insumo, $this>
     */
    public function insumo(): BelongsTo
    {
        return $this->belongsTo(Insumo::class);
    }
}
