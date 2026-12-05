<?php

declare(strict_types=1);

namespace Exclie\DataExport\Enums;

enum ExportStatus: string
{
    /** Solicitada y consentida; aún no empieza a construirse. */
    case Pending = 'pending';

    /** Alguna sección en curso. Sobrevive al reinicio horario del worker. */
    case Building = 'building';

    /** ZIP cerrado y disponible. El enlace ya es válido. */
    case Ready = 'ready';

    /** Descargada. Si delete_after_download, el objeto ya no existe. */
    case Downloaded = 'downloaded';

    /** Venció sin descargarse; el objeto fue barrido por retención. */
    case Expired = 'expired';

    case Failed = 'failed';

    public function isTerminal(): bool
    {
        return in_array($this, [self::Downloaded, self::Expired, self::Failed], true);
    }

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'En espera',
            self::Building => 'Preparando',
            self::Ready => 'Lista para descargar',
            self::Downloaded => 'Descargada',
            self::Expired => 'Expirada',
            self::Failed => 'Falló',
        };
    }
}
