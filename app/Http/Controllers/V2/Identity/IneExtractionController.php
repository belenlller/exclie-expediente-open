<?php

declare(strict_types=1);

namespace App\Http\Controllers\V2\Identity;

use App\Domain\Identity\Actions\ExtractIdentityFromIneAction;
use App\Domain\Identity\DTOs\ExtractIneDTO;
use App\Http\Controllers\Controller;
use App\Http\Requests\Identity\ExtractIneRequest;
use Illuminate\Http\JsonResponse;

class IneExtractionController extends Controller
{
    public function extract(ExtractIneRequest $request, ExtractIdentityFromIneAction $action): JsonResponse
    {
        $dto = ExtractIneDTO::fromRequest($request);

        try {
            return response()->json($action->execute($dto, $request->user(), $request->ip()));
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'No se pudo procesar el documento. Intenta de nuevo.',
            ], 502);
        }
    }
}
