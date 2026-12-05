<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Versión publicada de un documento legal (aviso de privacidad, condiciones). Guarda metadatos y el hash del archivo
 * de la vista; el texto vive en resources/views/legal. Ver App\Domain\Privacy\Services\LegalDocumentRegistry.
 */
class LegalDocument extends Model
{
    protected $fillable = ['type', 'version', 'title', 'view', 'content_sha256', 'effective_from', 'requires_acceptance'];

    protected $casts = [
        'effective_from' => 'date',
        'requires_acceptance' => 'boolean',
    ];
}
