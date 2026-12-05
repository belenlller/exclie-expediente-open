<?php

namespace App\Http\Requests;

use App\Domain\Clinical\Services\DashboardIndicatorsService;
use App\Domain\Clinical\Services\DashboardPeriodResolver;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Parámetros del tablero de inicio:
 *  - `periodo` (7d|15d|mes|3m|6m|12m). Sin periodo, el tablero sugiere uno según la historia del médico.
 *  - `alcance` (mio|establecimiento|u{id de usuario de un médico}). Solo administración puede pedir algo distinto de
 *    «mio», y el médico tiene que ser del establecimiento actual: si no, 403. Un médico sin ese permiso no puede pedir
 *    el alcance de otro.
 * Un valor con forma desconocida regresa al tablero limpio: redirigir «atrás» podría volver a la misma URL inválida.
 */
class ShowDashboardRequest extends FormRequest
{
    private const SCOPE_FORMAT = '/^(mio|establecimiento|u[1-9]\d{0,9})$/';

    protected $redirectRoute = 'v2.dashboard';

    public function authorize(): bool
    {
        $user = $this->user();
        if ($user === null) {
            return false;
        }

        $scope = $this->query('alcance');
        if (! is_string($scope) || ! preg_match(self::SCOPE_FORMAT, $scope)) {
            return true; // sin alcance, o con una forma que rechazan las reglas de abajo
        }

        return app(DashboardIndicatorsService::class)
            ->mayRequestScope($user, (int) ($user->current_organization_id ?? 0), $scope);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'periodo' => ['nullable', 'string', Rule::in(DashboardPeriodResolver::PERIODS)],
            'alcance' => ['nullable', 'string', 'regex:'.self::SCOPE_FORMAT],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'periodo.in' => 'El periodo del tablero no es válido.',
            'alcance.regex' => 'El alcance del tablero no es válido.',
        ];
    }
}
