<?php

namespace App\Mcp\Resources;

use App\Models\MedicalCatalog;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Attributes\Uri;
use Laravel\Mcp\Server\Resource;

#[Title('CIE-11 Catalog')]
#[Description('Catálogo de códigos CIE-11 para diagnósticos')]
#[Uri('catalog://cie11')]
class Cie11CatalogResource extends Resource
{
    protected string $mimeType = 'application/json';

    public function handle(Request $request): Response
    {
        $codes = MedicalCatalog::where('code_system', 'CIE-11')
            ->select('code', 'description')
            ->limit(100)
            ->get();

        return Response::json([
            'code_system' => 'CIE-11',
            'total' => $codes->count(),
            'codes' => $codes->toArray(),
        ]);
    }
}
