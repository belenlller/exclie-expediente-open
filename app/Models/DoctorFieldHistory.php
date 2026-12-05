<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class DoctorFieldHistory extends Model
{
    protected $table = 'doctor_field_history';

    protected $fillable = [
        'user_id',
        'organization_id',
        'field_name',
        'field_value',
        'usage_count',
        'last_used_at',
    ];

    protected $casts = [
        'last_used_at' => 'datetime',
        'usage_count' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * Registrar o actualizar el uso de un campo
     */
    public static function recordUsage(int $userId, int $organizationId, string $fieldName, string $fieldValue): void
    {
        $fieldValue = trim($fieldValue);
        if ($fieldValue === '' || $userId <= 0 || $organizationId <= 0) {
            return;
        }

        try {
            $existing = DB::table('doctor_field_history')
                ->where('user_id', $userId)
                ->where('organization_id', $organizationId)
                ->where('field_name', $fieldName)
                ->where('field_value', $fieldValue)
                ->first();

            if ($existing) {
                DB::table('doctor_field_history')
                    ->where('id', $existing->id)
                    ->update([
                        'usage_count' => DB::raw('usage_count + 1'),
                        'last_used_at' => now(),
                        'updated_at' => now(),
                    ]);

                return;
            }

            DB::table('doctor_field_history')->insert([
                'user_id' => $userId,
                'organization_id' => $organizationId,
                'field_name' => $fieldName,
                'field_value' => $fieldValue,
                'usage_count' => 1,
                'last_used_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (\Throwable $e) {
            // Never break consultation saving because of history suggestions.
            Log::warning('DoctorFieldHistory::recordUsage failed', [
                'user_id' => $userId,
                'organization_id' => $organizationId,
                'field_name' => $fieldName,
                'message' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Obtener sugerencias para un campo específico
     */
    public static function getSuggestions(int $userId, int $organizationId, string $fieldName, int $limit = 10): array
    {
        return self::where('user_id', $userId)
            ->where('organization_id', $organizationId)
            ->where('field_name', $fieldName)
            ->orderByDesc('usage_count')
            ->orderByDesc('last_used_at')
            ->limit($limit)
            ->pluck('field_value')
            ->toArray();
    }
}
