<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentRecordatorio extends Model
{
    protected $table = 'payment_recordatorios';

    public $timestamps = false;

    protected $fillable = [
        'id_pago',
        'reminder_type',
        'sent_at',
    ];

    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
        ];
    }

    public function pago(): BelongsTo
    {
        return $this->belongsTo(Payments::class, 'id_pago');
    }
}
