<?php

namespace App\Domain\Privacy\Services;

use App\Models\LegalAcceptance;
use App\Models\LegalDocument;
use App\Models\User;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Versiones vigentes de los documentos legales (config privacy.documents). La fila de legal_documents se registra
 * sola la primera vez que se consulta una versión nueva, con el hash del archivo de la vista que contiene el texto.
 */
final class LegalDocumentRegistry
{
    public function current(string $type): LegalDocument
    {
        $cfg = config("privacy.documents.{$type}");
        if (! is_array($cfg)) {
            throw new InvalidArgumentException("Documento legal desconocido: {$type}");
        }

        return LegalDocument::firstOrCreate(
            ['type' => $type, 'version' => $cfg['version']],
            [
                'title' => $cfg['title'],
                'view' => $cfg['view'],
                'content_sha256' => self::viewHash($cfg['view']),
                'effective_from' => $cfg['effective_from'],
                'requires_acceptance' => (bool) $cfg['requires_acceptance'],
            ]
        );
    }

    /**
     * Documentos que el usuario debe (re)aceptar: los de $types que piden aceptación y cuya versión vigente no ha
     * aceptado.
     *
     * @param  list<string>  $types
     * @return Collection<int, LegalDocument>
     */
    public function pendingFor(User $user, array $types): Collection
    {
        $docs = collect($types)->map(fn (string $t) => $this->current($t))->filter->requires_acceptance->values();
        if ($docs->isEmpty()) {
            return $docs;
        }
        $accepted = LegalAcceptance::query()
            ->where('user_id', $user->id)
            ->whereIn('legal_document_id', $docs->pluck('id'))
            ->pluck('legal_document_id')
            ->all();

        return $docs->reject(fn (LegalDocument $d) => in_array($d->id, $accepted, true))->values();
    }

    public static function viewHash(string $view): string
    {
        $path = view()->getFinder()->find($view);

        return hash('sha256', (string) file_get_contents($path));
    }
}
