<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Notifications\Notifiable;

/**
 * @property int $id
 * @property int|null $id_plan
 * @property int|null $id_point
 * @property string|null $nombre
 * @property string|null $apellido
 * @property string|null $email
 * @property string|null $direccion
 * @property string|null $telefono
 * @property string|null $ip
 * @property string|null $imagen
 * @property bool $is_banned
 * @property string|null $mp_client_token
 * @property-read Contracts|null $contract
 * @property-read Access_Point|null $accessPoint
 */
class Client extends Model
{
    // borrado lógico
    use HasFactory;
    use Notifiable;
    use SoftDeletes;

    // Nombre de la tabla
    protected $table = 'cliente';

    // Clave primaria solo si no es id
    // protected $primaryKey = 'id_cliente';

    // si no se usa timestamps (created_at / updated_at)
    // public $timestamps = false;

    protected $fillable = [
        'id_plan',
        'id_point',
        'nombre',
        'apellido',
        'email',
        'direccion',
        'telefono',
        'ip',
        'imagen',
        'is_banned',
        'mp_client_token',
        'mp_preapproval_id',
    ];

    protected function casts(): array
    {
        return [
            'is_banned' => 'boolean',
        ];
    }

    // Relación con el modelo de contratos uno a uno.
    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contracts::class, 'id_plan');
    }

    // Relación con el modelo de pagos uno a muchos.
    public function pagos(): HasMany
    {
        return $this->hasMany(Payments::class, 'id_cliente');
    }

    // Relación con el modelo de puntos de acceso uno a uno.
    public function accessPoint(): BelongsTo
    {
        return $this->belongsTo(Access_Point::class, 'id_point');
    }
    /*
    public function getDebtorsCountAttribute()
    {
        return $this->pagos()->where('estado', '0')->count();
    }

    public function getPaidCountAttribute()
    {
        return $this->pagos()->where('estado', '1')->count();
    }
    */
}
