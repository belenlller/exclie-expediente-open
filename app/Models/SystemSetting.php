<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

class SystemSetting extends Model
{
    use HasFactory;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'system_settings';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<string>
     */
    protected $fillable = [
        'key',
        'value',
        'type',
        'description',
        'is_encrypted',
        'is_system',
        'category',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'is_encrypted' => 'boolean',
        'is_system' => 'boolean',
    ];

    /**
     * Cache key prefix for system settings.
     */
    protected static string $cachePrefix = 'system_setting_';

    /**
     * Cache duration in seconds (1 hour).
     */
    protected static int $cacheDuration = 3600;

    /**
     * Valid setting types.
     *
     * @var array<string>
     */
    protected static array $validTypes = ['string', 'json', 'boolean', 'encrypted', 'number'];

    /**
     * Boot the model.
     */
    protected static function boot(): void
    {
        parent::boot();

        static::saved(function ($setting) {
            static::clearCache($setting->key);
        });

        static::deleted(function ($setting) {
            static::clearCache($setting->key);
        });
    }

    /**
     * Get a setting value by key.
     */
    public static function getValue(string $key, mixed $default = null): mixed
    {
        $cacheKey = static::$cachePrefix.$key;

        return Cache::remember($cacheKey, static::$cacheDuration, function () use ($key, $default) {
            $setting = static::where('key', $key)->first();

            if (! $setting) {
                return $default;
            }

            return $setting->getProcessedValue();
        });
    }

    /**
     * Set a setting value.
     */
    public static function setValue(
        string $key,
        mixed $value,
        string $type = 'string',
        array $options = []
    ): static {
        if (! in_array($type, static::$validTypes, true)) {
            throw new \InvalidArgumentException("Invalid setting type: {$type}");
        }

        $isEncrypted = $options['is_encrypted'] ?? ($type === 'encrypted');
        $description = $options['description'] ?? null;
        $isSystem = $options['is_system'] ?? false;
        $category = $options['category'] ?? 'general';

        // Encrypt value if needed
        if ($isEncrypted && $value !== null) {
            $value = Crypt::encryptString(is_string($value) ? $value : json_encode($value));
        }

        // Convert value to string for storage if not encrypted
        if (! $isEncrypted) {
            $value = match ($type) {
                'json' => json_encode($value),
                'boolean' => $value ? '1' : '0',
                'number' => (string) $value,
                default => (string) $value,
            };
        }

        $setting = static::updateOrCreate(
            ['key' => $key],
            [
                'value' => $value,
                'type' => $type,
                'description' => $description,
                'is_encrypted' => $isEncrypted,
                'is_system' => $isSystem,
                'category' => $category,
            ]
        );

        static::clearCache($key);

        return $setting;
    }

    /**
     * Check if a setting exists.
     */
    public static function has(string $key): bool
    {
        return static::where('key', $key)->exists();
    }

    /**
     * Delete a setting by key.
     */
    public static function deleteByKey(string $key): bool
    {
        $setting = static::where('key', $key)->first();

        if ($setting) {
            static::clearCache($key);

            return $setting->delete();
        }

        return false;
    }

    /**
     * Get all settings by category.
     */
    public static function getByCategory(string $category): array
    {
        return static::where('category', $category)
            ->get()
            ->mapWithKeys(function ($setting) {
                return [$setting->key => $setting->getProcessedValue()];
            })
            ->toArray();
    }

    /**
     * Get all settings as an array.
     */
    public static function getAll(): array
    {
        $cacheKey = static::$cachePrefix.'all';

        return Cache::remember($cacheKey, static::$cacheDuration, function () {
            return static::all()
                ->mapWithKeys(function ($setting) {
                    return [$setting->key => $setting->getProcessedValue()];
                })
                ->toArray();
        });
    }

    /**
     * Get settings with metadata.
     */
    public static function getAllWithMetadata(): array
    {
        return static::all()
            ->map(function ($setting) {
                return [
                    'key' => $setting->key,
                    'value' => $setting->getProcessedValue(),
                    'type' => $setting->type,
                    'description' => $setting->description,
                    'is_encrypted' => $setting->is_encrypted,
                    'is_system' => $setting->is_system,
                    'category' => $setting->category,
                ];
            })
            ->toArray();
    }

    /**
     * Clear cache for a specific key or all keys.
     */
    public static function clearCache(?string $key = null): void
    {
        if ($key) {
            Cache::forget(static::$cachePrefix.$key);
        }
        Cache::forget(static::$cachePrefix.'all');
    }

    /**
     * Flush all setting caches.
     */
    public static function flushCache(): void
    {
        // Note: In production, you might want to use Cache::tags() if supported
        static::clearCache();
    }

    /**
     * Get the processed value based on type.
     */
    public function getProcessedValue(): mixed
    {
        // Decrypt if encrypted
        if ($this->is_encrypted && $this->value !== null) {
            try {
                $decrypted = Crypt::decryptString($this->value);

                // If the type is encrypted, return as-is (it's a sensitive string)
                if ($this->type === 'encrypted') {
                    return $decrypted;
                }

                // Otherwise, decode if it was a JSON encrypted value
                return json_decode($decrypted, true) ?? $decrypted;
            } catch (\Illuminate\Contracts\Encryption\DecryptException $e) {
                // If decryption fails, return null or throw exception
                return null;
            }
        }

        // Process based on type
        return match ($this->type) {
            'json' => $this->value ? json_decode($this->value, true) : null,
            'boolean' => $this->value === '1' || $this->value === 'true' || $this->value === true,
            'number' => is_numeric($this->value) ? (float) $this->value : null,
            default => $this->value,
        };
    }

    /**
     * Setters with type-specific convenience methods.
     */

    /**
     * Set an encrypted value (for API keys, passwords, tokens).
     */
    public static function setEncrypted(string $key, string $value, array $options = []): static
    {
        return static::setValue($key, $value, 'encrypted', array_merge($options, ['is_encrypted' => true]));
    }

    /**
     * Set a boolean value.
     */
    public static function setBoolean(string $key, bool $value, array $options = []): static
    {
        return static::setValue($key, $value, 'boolean', $options);
    }

    /**
     * Set a JSON value.
     */
    public static function setJson(string $key, array|object $value, array $options = []): static
    {
        return static::setValue($key, $value, 'json', $options);
    }

    /**
     * Set a numeric value.
     */
    public static function setNumber(string $key, int|float $value, array $options = []): static
    {
        return static::setValue($key, $value, 'number', $options);
    }

    /**
     * Get the raw database value.
     */
    public function getRawValue(): ?string
    {
        return $this->value;
    }

    /**
     * Scope to filter by category.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeByCategory($query, string $category)
    {
        return $query->where('category', $category);
    }

    /**
     * Scope to filter by system settings only.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeSystem($query)
    {
        return $query->where('is_system', true);
    }

    /**
     * Scope to filter by user settings only.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeUser($query)
    {
        return $query->where('is_system', false);
    }

    /**
     * Scope to filter encrypted settings.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeEncrypted($query)
    {
        return $query->where('is_encrypted', true);
    }
}
