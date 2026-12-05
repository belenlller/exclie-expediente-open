<?php

namespace App\Mcp\Resources;

use App\Models\Medication;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Attributes\Uri;
use Laravel\Mcp\Server\Resource;

#[Title('Medication Catalog')]
#[Description('Catálogo de medicamentos disponibles')]
#[Uri('catalog://medications')]
class MedicationCatalogResource extends Resource
{
    protected string $mimeType = 'application/json';

    public function handle(Request $request): Response
    {
        $medications = Medication::where('is_active', true)
            ->select('id', 'name', 'generic_name', 'presentation', 'concentration', 'laboratory')
            ->limit(100)
            ->get();

        return Response::json([
            'total' => $medications->count(),
            'medications' => $medications->toArray(),
        ]);
    }
}
