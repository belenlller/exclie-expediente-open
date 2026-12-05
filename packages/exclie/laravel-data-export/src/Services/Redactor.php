<?php

declare(strict_types=1);

namespace Exclie\DataExport\Services;

/**
 * Última red antes de escribir: quita del paquete cualquier clave que sea un secreto.
 *
 * Se aplica a TODA fila, incluso a las que pasaron por un transform propio de la aplicación.
 * La razón es deliberada: un transform nuevo escrito por alguien más no debe poder filtrar una
 * llave por descuido. Ver config/data-export.php → 'redact'.
 *
 * Los tokens de acceso por enlace (magic link del portal, cuestionarios) pesan tanto como las
 * llaves de API: dan entrada a expedientes sin login.
 */
final readonly class Redactor
{
    /** @param array<int, string> $keys */
    public function __construct(private array $keys) {}

    public static function fromConfig(): self
    {
        return new self(array_map(
            static fn (string $k) => strtolower($k),
            (array) config('data-export.redact', [])
        ));
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public function scrub(array $row): array
    {
        foreach ($row as $key => $value) {
            if (is_array($value)) {
                $row[$key] = $this->scrub($value);

                continue;
            }

            if ($this->isSecret((string) $key)) {
                $row[$key] = null;
            }
        }

        return $row;
    }

    /** Coincidencia por contención, no exacta: cubre 'gemini_api_key', 'stripe_secret_key'. */
    private function isSecret(string $key): bool
    {
        $key = strtolower($key);

        foreach ($this->keys as $secret) {
            if (str_contains($key, $secret)) {
                return true;
            }
        }

        return false;
    }
}
