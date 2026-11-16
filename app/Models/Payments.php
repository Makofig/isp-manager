<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $id_cliente
 * @property int $id_cuota
 * @property float $costo
 * @property float $abonado
 * @property float $recargo_mp
 * @property float|null $monto_mp
 * @property float|null $monto_cobrado_mp
 * @property float|null $comision_mp
 * @property bool $estado
 * @property string|null $estado_cobro
 * @property string|null $canal_cobro
 * @property Carbon|null $fecha_pago
 * @property Carbon|null $fecha_vencimiento
 * @property Carbon|null $pagado_en
 * @property string|null $token
 * @property string|null $mp_preference_id
 * @property string|null $mp_payment_id
 * @property array<string, mixed>|null $mp_metadata
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Client|null $clients
 * @property-read Quota|null $cuota
 */
class Payments extends Model
{
    use HasFactory;

    // Nombre de la tabla
    protected $table = 'pagos';

    protected $fillable = [
        'id_cliente',
        'id_cuota',
        'costo',
        'abonado',
        'recargo_mp',
        'monto_mp',
        'monto_cobrado_mp',
        'comision_mp',
        'estado',
        'estado_cobro',
        'canal_cobro',
        'fecha_pago',
        'fecha_vencimiento',
        'pagado_en',
        'comentario',
        'image',
        'image2',
        'token',
        'mp_preference_id',
        'mp_payment_id',
        'mp_metadata',
    ];

    protected function casts(): array
    {
        return [
            'costo' => 'decimal:2',
            'abonado' => 'decimal:2',
            'recargo_mp' => 'decimal:2',
            'monto_mp' => 'decimal:2',
            'monto_cobrado_mp' => 'decimal:2',
            'comision_mp' => 'decimal:2',
            'estado' => 'boolean',
            'fecha_pago' => 'datetime',
            'fecha_vencimiento' => 'date',
            'pagado_en' => 'datetime',
            'mp_metadata' => 'array',
        ];
    }

    /**
     * Store the due date as a plain date (Y-m-d) instead of a datetime string.
     * The `date` cast still returns a Carbon instance on read.
     */
    protected function fechaVencimiento(): Attribute
    {
        return Attribute::make(
            set: fn ($value) => $value === null
                ? null
                : Carbon::parse($value)->toDateString(),
        );
    }

    // Relación con el modelo de cliente uno a muchos
    public function clients(): BelongsTo
    {
        return $this->belongsTo(Client::class, 'id_cliente')->withTrashed();
    }

    // Relación con el modelo de cuotas uno a muchos
    public function cuota(): BelongsTo
    {
        return $this->belongsTo(Quota::class, 'id_cuota');
    }

    // Intentos de pago en Mercado Pago (una preferencia puede generar varios)
    public function intentos(): HasMany
    {
        return $this->hasMany(PaymentAttempt::class, 'id_pago');
    }

    // Recordatorios enviados para este pago
    public function recordatorios(): HasMany
    {
        return $this->hasMany(PaymentRecordatorio::class, 'id_pago');
    }

    /**
     * Amount still owed for this payment.
     */
    public function saldoPendiente(): float
    {
        return max(0, (float) $this->costo - (float) $this->abonado);
    }

    public function estaPagado(): bool
    {
        return $this->estado_cobro === 'pagado';
    }
}
