<?php

namespace App\Domain\Signing\Services;

use App\Models\IssuedDocument;
use App\Models\Organization;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;

/** PDF del documento emitido, siempre desde el snapshot firmado (determinista). */
final class IssuedDocumentRenderer
{
    public function pdf(IssuedDocument $doc): \Barryvdh\DomPDF\PDF
    {
        $s = $doc->snapshotData();
        $tz = self::timezone($doc);

        // Las vistas por tipo extienden signed/layout: las secciones se evalúan antes que el layout, así que las
        // variables comunes llegan desde aquí.
        return Pdf::loadView('clinical.pdf.signed.'.$doc->type, [
            'doc' => $doc,
            's' => $s,
            'i' => $s['issuer'] ?? [],
            'p' => $s['patient'] ?? [],
            'c' => $s['content'] ?? [],
            'ctx' => $s['context'] ?? [],
            'utc' => fn (?string $v) => $v ? Carbon::parse($v)->setTimezone($tz)->format('d/m/Y H:i') : '',
            'qr' => QrRenderer::dataUri($doc->verificationUrl()),
            'tz' => $tz,
        ])->setPaper('letter', 'portrait');
    }

    public static function timezone(IssuedDocument $doc): string
    {
        return Organization::query()->whereKey($doc->organization_id)->value('timezone') ?: 'America/Chihuahua';
    }
}
