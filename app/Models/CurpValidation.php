<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Bitácora de validaciones de CURP contra RENAPO (Verificamex). Cada consulta cobra: el renglón es la evidencia de
 * quién la hizo y qué respondió RENAPO (`response`), y es la única fuente de los datos que se aplican al expediente.
 */
class CurpValidation extends Model
{
    /**
     * Minutos que vale una validación para aplicar sus datos al expediente. Es la misma ventana con la que el alta de
     * pacientes sella `curp_verified_at` (CreatePatientAction::getRecentCurpVerification).
     */
    public const VIGENCIA_MINUTOS = 15;

    protected $fillable = [
        'user_id',
        'curp',
        'status',
        'response',
        'error_message',
    ];

    protected $casts = [
        'response' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * La validación válida más reciente de esa CURP hecha por esa cuenta dentro de la vigencia. Sin cuenta, ninguna:
     * una validación de otra persona nunca autoriza a aplicar datos.
     */
    public static function latestValidFor(string $curp, ?int $userId): ?self
    {
        if ($userId === null) {
            return null;
        }

        return static::query()
            ->where('curp', strtoupper(trim($curp)))
            ->where('status', 'valid')
            ->where('user_id', $userId)
            ->where('created_at', '>=', now()->subMinutes(self::VIGENCIA_MINUTOS))
            ->latest('id')
            ->first();
    }
}
