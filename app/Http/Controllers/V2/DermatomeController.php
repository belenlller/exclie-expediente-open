<?php

namespace App\Http\Controllers\V2;

use App\Http\Controllers\Controller;
use App\Models\Dermatome;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

class DermatomeController extends Controller
{
    /**
     * Catálogo de los 32 dermatomas (3 trigéminos + 29 espinales).
     *
     * Cacheado por 1 hora — el catálogo cambia raramente.
     */
    public function catalog(): JsonResponse
    {
        $catalog = Cache::remember('v2.dermatomes.catalog', 3600, function () {
            return Dermatome::query()
                ->orderBy('sort_order')
                ->get(['id', 'code', 'region', 'spinal', 'description', 'covers', 'fill_color', 'sort_order']);
        });

        return response()->json([
            'data' => $catalog,
            'count' => $catalog->count(),
            'attribution' => 'Anatomical SVG: Goran tek-en (Wikimedia Commons), CC BY-SA 4.0',
        ]);
    }
}
