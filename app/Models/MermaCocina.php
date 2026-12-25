<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MermaCocina extends Model
{
    protected $table = 'mermas_cocina';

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
     * Platillo del que sobraron las porciones.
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
}
