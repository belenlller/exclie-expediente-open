<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Domain\Demo\Actions\LoginDemoUserAction;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class DemoLoginController extends Controller
{
    public function __invoke(Request $request, LoginDemoUserAction $action): RedirectResponse
    {
        abort_unless((bool) config('demo.enabled'), 404);
        $action->execute($request);

        return redirect()->route('v2.dashboard');
    }
}
