<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Models\MxState;
use Inertia\Inertia;
use Inertia\Response;

class MxStateController extends Controller
{
    public function index(): Response
    {
        $states = MxState::query()
            ->orderBy('inegi_code')
            ->get(['id', 'inegi_code', 'name', 'curp_code']);

        return Inertia::render('Catalogs/MxStates/Index', [
            'states' => $states,
        ]);
    }
}
