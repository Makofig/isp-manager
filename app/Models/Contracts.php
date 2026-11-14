<?php

namespace App\Models;

use App\Services\Payments\MpPricingService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Contracts extends Model
{
    use HasFactory;

    // nombre de la tabla
    protected $table = 'plan';

    protected $fillable = [
        'nombre',
        'megabytes',
        'costo',
        'costo_mp',
    ];

    protected function casts(): array
    {
        return [
            'costo' => 'decimal:2',
            'costo_mp' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        // Keep the Mercado Pago price in sync with the base price.
        static::saving(function (Contracts $plan) {
            if ($plan->costo_mp === null || $plan->isDirty('costo')) {
                $plan->costo_mp = app(MpPricingService::class)->grossFor((float) $plan->costo);
            }
        });
    }

    // Relación con el modelo cliente uno a muchos.
    public function clients()
    {
        return $this->hasMany(Client::class, 'id_plan');
    }
}
