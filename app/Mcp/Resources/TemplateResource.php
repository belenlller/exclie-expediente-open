<?php

namespace App\Mcp\Resources;

use App\Models\MedicalTemplate;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Contracts\HasUriTemplate;
use Laravel\Mcp\Server\Resource;

#[Title('Medical Templates')]
#[Description('Plantillas médicas: receta, orden, nota quirúrgica')]
class TemplateResource extends Resource implements HasUriTemplate
{
    protected string $mimeType = 'application/json';

    public function uriTemplate(): string
    {
        return 'template://{type}';
    }

    public function handle(Request $request): Response
    {
        $type = $request->string('type', 'prescription');

        $templates = MedicalTemplate::where('type', $type)
            ->where('is_active', true)
            ->select('id', 'name', 'type', 'content')
            ->limit(50)
            ->get();

        if ($templates->isEmpty()) {
            return Response::text("No hay plantillas disponibles para tipo: {$type}");
        }

        return Response::json([
            'type' => $type,
            'total' => $templates->count(),
            'templates' => $templates->toArray(),
        ]);
    }
}
