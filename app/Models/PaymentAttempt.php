<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PaymentAttempt extends Model
{
    use HasFactory;

    protected $table = 'pagos_intentos';

    protected $fillable = [
        'id_pago',
        'mp_payment_id',
        'mp_status',
        'mp_status_detail',
        'mp_payment_method',
        'mp_payment_type',
        'monto',
        'moneda',
        'mp_created_at',
        'payload',
    ];

    protected function casts(): array
    {
        return [
            'monto' => 'decimal:2',
            'mp_created_at' => 'datetime',
            'payload' => 'array',
        ];
    }

    public function pago()
    {
        return $this->belongsTo(Payments::class, 'id_pago');
    }
}
