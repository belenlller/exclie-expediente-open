<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Models\MxPostalCode;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MxPostalCodeController extends Controller
{
    public function index(Request $request): Response
    {
        $q = trim((string) $request->query('q', ''));

        $results = [];
        if ($q !== '' && strlen($q) >= 3) {
            $results = MxPostalCode::query()
                ->with(['state:id,name', 'municipality:id,name'])
                ->where(function ($builder) use ($q) {
                    $builder
                        ->where('postal_code', 'like', $q.'%')
                        ->orWhere('settlement', 'like', '%'.$q.'%')
                        ->orWhere('city', 'like', '%'.$q.'%');
                })
                ->limit(100)
                ->get();
        }

        return Inertia::render('Catalogs/MxPostalCodes/Index', [
            'q' => $q,
            'results' => $results,
        ]);
    }
}
