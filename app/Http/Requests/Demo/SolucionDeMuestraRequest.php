<?php

declare(strict_types=1);

namespace App\Http\Requests\Demo;

use App\Domain\Demo\Soluciones\CatalogoDeSoluciones;
use App\Domain\Demo\Soluciones\SolucionDeMuestra;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Lo que elige el visitante en una solución de muestra. Página pública (la instalación la revisa EnsureInstalacionDemoJapon). Si
 * algo no es válido no se usa nada de lo escrito: la página sale con los valores de ejemplo, un aviso y código 422.
 */
class SolucionDeMuestraRequest extends FormRequest
{
    private bool $rechazada = false;

    public function authorize(): bool
    {
        return true;
    }

    public function solucion(): SolucionDeMuestra
    {
        return app(CatalogoDeSoluciones::class)->buscar((string) $this->route('solucion')) ?? abort(404);
    }

    public function rules(): array
    {
        return $this->solucion()->reglas();
    }

    /** Solo la dirección: el cuerpo de una petición GET no cuenta. */
    public function validationData(): array
    {
        return $this->query->all();
    }

    protected function failedValidation(Validator $validator): void
    {
        $this->rechazada = true;
    }

    public function rechazada(): bool
    {
        return $this->rechazada;
    }

    /** @return array<string, mixed> */
    public function entrada(): array
    {
        return $this->rechazada ? [] : array_filter($this->validated(), fn (mixed $v): bool => $v !== null);
    }
}
