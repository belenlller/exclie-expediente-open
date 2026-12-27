<?php

namespace Tests\Feature\Idioma;

use App\Support\ValidadorEnUnIdioma;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Cada mensaje de validación sale completo en un solo idioma: el del usuario o, si falta el nombre del campo, español. */
class MensajesDeValidacionEnUnIdiomaTest extends TestCase
{
    /** Los nombres que da ConsultationStoreRequest, con uno que no está en lang/<idioma>/atributos.php. */
    private const NOMBRES = [
        'consulted_at' => 'fecha de la consulta', 'pulse' => 'frecuencia cardiaca', 'prescriptions.*.medication' => 'medicamento :position',
        'fin' => 'fin de la vigencia', 'inicio' => 'inicio de la vigencia', 'password' => 'contraseña', 'sex' => 'sexo',
        'raro' => 'campo sin traducir',
    ];

    private function errores(string $idioma, array $datos, array $reglas, array $mensajes = []): array
    {
        app()->setLocale($idioma);

        return Validator::make($datos, $reglas, $mensajes, self::NOMBRES)->errors()->toArray();
    }

    /** @return array<string, array{string, list<string>}> */
    public static function idiomas(): array
    {
        return [
            'es' => ['es', ['fecha de la consulta', 'frecuencia cardiaca', 'medicamento 2', 'fin de la vigencia', 'inicio de la vigencia', 'sexo']],
            'en' => ['en', ['visit date', 'heart rate', 'medication 2', 'end of validity', 'start of validity', 'sex']],
            'ja' => ['ja', ['診察日', '心拍数', '薬剤2', '有効期間の終了日', '有効期間の開始日', '性別']],
        ];
    }

    #[DataProvider('idiomas')]
    public function test_el_nombre_del_campo_sale_en_el_idioma_del_mensaje(string $idioma, array $nombres): void
    {
        $e = $this->errores($idioma,
            ['consulted_at' => 'no-es-fecha', 'pulse' => 'mucho', 'prescriptions' => [['medication' => 'x'], ['medication' => '']],
                'inicio' => '2026-12-02', 'fin' => '2026-12-01', 'sex' => 'X'],
            ['consulted_at' => 'date', 'pulse' => 'integer', 'prescriptions.*.medication' => 'required', 'inicio' => 'date', 'fin' => 'date|after:inicio',
                'sex' => [Rule::in(['F', 'M'])]]);

        $textos = [$e['consulted_at'][0], $e['pulse'][0], $e['prescriptions.1.medication'][0], $e['fin'][0], $e['fin'][0], $e['sex'][0]];
        foreach ($nombres as $i => $nombre) {
            $this->assertStringContainsString($nombre, $textos[$i]);
        }
        if ($idioma !== 'es') {
            foreach (self::NOMBRES as $enEspanol) {
                $this->assertStringNotContainsString(str_replace(':position', '2', $enEspanol), implode("\n", $textos));
            }
        }
    }

    public function test_sin_traduccion_del_campo_el_mensaje_entero_sale_en_espanol(): void
    {
        $es = $this->errores('es', [], ['raro' => 'required'])['raro'];
        $this->assertStringContainsString('campo sin traducir', $es[0]);
        foreach (['en', 'ja', 'fr', 'ko'] as $idioma) {
            $this->assertSame($es, $this->errores($idioma, [], ['raro' => 'required'])['raro'], $idioma);
            $this->assertSame($idioma, app()->getLocale(), 'no mueve el idioma de la petición');
        }
        // Citado como el otro campo de la regla, también.
        $regla = ['inicio' => 'required_with:raro'];
        $this->assertSame($this->errores('es', ['raro' => '1'], $regla), $this->errores('en', ['raro' => '1'], $regla));
        // Y uno traducido junto a otro que no lo está sigue en su idioma.
        $dos = $this->errores('en', [], ['raro' => 'required', 'sex' => 'required']);
        $this->assertStringNotContainsString('sexo', $dos['sex'][0]);
    }

    public function test_las_reglas_con_objeto_tampoco_se_mezclan(): void
    {
        foreach (['en' => 'password', 'ja' => 'パスワード'] as $idioma => $nombre) {
            $e = implode("\n", $this->errores($idioma, ['password' => 'abc'], ['password' => Password::min(12)->mixedCase()->numbers()])['password']);
            $this->assertStringContainsString($nombre, $e);
            $this->assertStringNotContainsString('contraseña', $e);
        }
    }

    public function test_un_mensaje_escrito_por_la_aplicacion_no_se_toca(): void
    {
        $mensaje = ['consulted_at.required' => 'Escribe la :attribute.'];
        $this->assertSame('Escribe la fecha de la consulta.', $this->errores('en', [], ['consulted_at' => 'required'], $mensaje)['consulted_at'][0]);
    }

    public function test_frances_y_coreano_siguen_en_espanol(): void
    {
        $es = $this->errores('es', [], ['consulted_at' => 'required']);
        $this->assertSame($es, $this->errores('fr', [], ['consulted_at' => 'required']));
        $this->assertSame($es, $this->errores('ko', [], ['consulted_at' => 'required']));
    }

    public function test_es_el_validador_de_toda_la_aplicacion_y_cubre_los_nombres_de_los_formularios(): void
    {
        $this->assertInstanceOf(ValidadorEnUnIdioma::class, Validator::make([], []));

        $nombres = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path('Http/Requests'), \FilesystemIterator::SKIP_DOTS)) as $archivo) {
            preg_match_all('/function (?:attributes|atributos\w+)\(.*?\n    \}/s', (string) file_get_contents((string) $archivo), $cuerpos);
            preg_match_all("/=>\s*'([^']+)'/", implode("\n", $cuerpos[0]), $m);
            array_push($nombres, ...$m[1]);
        }
        $this->assertGreaterThan(50, count($nombres));
        foreach (['es', 'en', 'ja'] as $idioma) {
            $this->assertSame([], array_values(array_diff(array_unique($nombres), array_keys(require lang_path("{$idioma}/atributos.php")))),
                "Faltan nombres de campo en lang/{$idioma}/atributos.php");
        }
    }
}
