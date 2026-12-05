<?php

namespace App\Http\Controllers\Clinical;

use App\Http\Controllers\Controller;
use App\Http\Requests\Clinical\StoreBiosignalChannelTemplateRequest;
use App\Models\BiosignalChannelTemplate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BiosignalChannelTemplateController extends Controller
{
    /**
     * Plantillas visibles para el médico (propias + compartidas de su org),
     * opcionalmente filtradas por tipo de señal del estudio abierto.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $templates = BiosignalChannelTemplate::query()
            ->visibleTo($user)
            ->when($request->filled('signal_type'), fn ($q) => $q->forSignalType($request->string('signal_type')))
            ->orderByDesc('is_shared')
            ->orderBy('name')
            ->get(['id', 'name', 'signal_type', 'is_shared', 'channels', 'filters', 'user_id'])
            ->map(fn (BiosignalChannelTemplate $t) => [
                'id' => $t->id,
                'name' => $t->name,
                'signal_type' => $t->signal_type,
                'is_shared' => $t->is_shared,
                'channels' => $t->channels,
                'filters' => $t->filters,
                'is_owner' => (int) $t->user_id === (int) $user->id,
            ]);

        return response()->json(['templates' => $templates]);
    }

    public function store(StoreBiosignalChannelTemplateRequest $request): JsonResponse
    {
        $user = $request->user();

        $template = BiosignalChannelTemplate::create([
            'user_id' => $user->id,
            'organization_id' => $user->current_organization_id,
            'name' => $request->string('name'),
            'signal_type' => $request->string('signal_type'),
            'is_shared' => $request->boolean('is_shared'),
            'channels' => $request->input('channels'),
            'filters' => $request->input('filters'),
        ]);

        return response()->json([
            'message' => 'Plantilla guardada.',
            'template' => [
                'id' => $template->id,
                'name' => $template->name,
                'signal_type' => $template->signal_type,
                'is_shared' => $template->is_shared,
                'channels' => $template->channels,
                'filters' => $template->filters,
                'is_owner' => true,
            ],
        ], 201);
    }

    /**
     * Borra una plantilla. Las compartidas las puede borrar cualquier médico de
     * la organización (decisión de producto); las privadas solo su dueño.
     */
    public function destroy(Request $request, BiosignalChannelTemplate $template): JsonResponse
    {
        $user = $request->user();

        abort_unless(
            (int) $template->organization_id === (int) $user->current_organization_id,
            404
        );

        $canDelete = $template->is_shared || (int) $template->user_id === (int) $user->id;
        abort_unless($canDelete, 403);

        $template->delete();

        return response()->json(['message' => 'Plantilla eliminada.']);
    }
}
