<?php

namespace App\Http\Controllers\Clinical;

use App\Domain\Clinical\Services\QuestionnaireInstrumentPresenter;
use App\Http\Controllers\Controller;
use App\Models\QuestionnaireInstrument;
use Illuminate\Http\JsonResponse;

/**
 * API del catálogo de cuestionarios clínicos (lectura).
 * Devuelve la definición data-driven del instrumento para que la UI la renderice.
 * Frontera de licencia: solo estructura + escalas; ninguna tabla normativa.
 */
class QuestionnaireCatalogController extends Controller
{
    public function index(): JsonResponse
    {
        $instruments = QuestionnaireInstrument::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'short_name', 'version', 'form', 'language'])
            ->map(fn ($i) => [
                'code' => $i->code,
                'name' => $i->name,
                'short_name' => $i->short_name,
                'version' => $i->version,
                'form' => $i->form,
                'language' => $i->language,
            ]);

        return response()->json(['instruments' => $instruments]);
    }

    public function show(string $code, QuestionnaireInstrumentPresenter $presenter): JsonResponse
    {
        $instrument = $presenter->findByCode($code);

        if (! $instrument) {
            return response()->json(['message' => 'Instrumento no encontrado.'], 404);
        }

        return response()->json(['instrument' => $presenter->present($instrument)]);
    }
}
