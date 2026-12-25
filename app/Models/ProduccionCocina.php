<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProduccionCocina extends Model
{
    protected $table = 'producciones_cocina';

    protected $fillable = [
        'platillo_id',
        'usuario_id',
        'porciones',
        'fecha',
    ];

    protected $casts = [
        'porciones' => 'integer',
        'fecha' => 'date:Y-m-d',
    ];

    /**
     * Platillo que se preparó en el lote.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Inventario – RF-INV-003
     *
     * @return BelongsTo<Platillo, $this>
     */
    public function platillo(): BelongsTo
    {
        return $this->belongsTo(Platillo::class);
    }

    /**
     * Usuario de cocina que registró el lote.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Inventario – RF-INV-003
     *
     * @return BelongsTo<User, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    /**
     * Insumos que el lote descontó del inventario de Cocina.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Inventario – RF-INV-003
     *
     * @return HasMany<ConsumoProduccion, $this>
     */
    public function consumos(): HasMany
    {
        return $this->hasMany(ConsumoProduccion::class);
    }
}
