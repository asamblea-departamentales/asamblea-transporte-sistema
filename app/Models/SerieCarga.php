<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SerieCarga extends Model
{
    protected $table = 'serie_vales';

    protected $fillable = [
        'nombre', 'valor', 'valor_compra',
        'fecha_emision', 'fecha_vencimiento', 'fecha_recibido',
        'correlativo_inicio', 'correlativo_fin', 'cantidad',
        'observaciones', 'activo', 'contrato_id', 'correlativo_actual',
    ];

    protected $casts = [
        'activo' => 'boolean',
        'fecha_emision' => 'date',
        'fecha_vencimiento' => 'date',
        'fecha_recibido' => 'date',
        'valor' => 'decimal:2',
        'valor_compra' => 'decimal:2',
    ];

    public function getEstaVigenteAttribute(): bool
    {
        return $this->activo && $this->fecha_vencimiento >= now()->toDateString();
    }

    public function getCorrelativoProximoAttribute(): int
    {
        return (int) ($this->correlativo_actual ?: $this->correlativo_inicio);
    }

    public function getStockDisponibleAttribute(): int
    {
        if ($this->correlativo_fin === null || $this->correlativo_inicio === null) {
            return max(0, (int) ($this->cantidad ?? 0));
        }

        $proximo = $this->correlativo_proximo;
        $fin = (int) $this->correlativo_fin;

        return max(0, $fin - $proximo + 1);
    }

    public function contrato()
    {
        return $this->belongsTo(ContratoCombustible::class, 'contrato_id');
    }
}
