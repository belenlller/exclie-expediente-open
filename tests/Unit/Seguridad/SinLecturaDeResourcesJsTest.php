<?php

namespace Tests\Unit\Seguridad;

use App\Domain\Clinical\Services\ControlledSubstances;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * El despliegue del EMR (~/deploy/desplegar-emr.sh, función clasificar) solo compila resources/js: no lo copia al
 * directorio vivo. Un PHP de app/ que lea un archivo de resources/js en tiempo de ejecución funciona en las pruebas y
 * da 500 en producción (revisión de prog/normas-1, 28-nov-2026: la receta de los grupos I a III leía un JSON de ahí).
 */
class SinLecturaDeResourcesJsTest extends TestCase
{
    /**
     * Herramientas de desarrollo que ya existían y leen el código fuente de Vue a propósito (inspección, no datos de la
     * aplicación). No se agregan otras: los datos que use el backend van en una carpeta que el despliegue copie.
     */
    private const HERRAMIENTAS_DE_DESARROLLO = [
        'Http/Controllers/Admin/DebugController.php',
        'Mcp/Tools/Dev/CompareV1V2Tool.php',
        'Mcp/Tools/Dev/GetPrimevueAuditTool.php',
        'Mcp/Tools/Dev/GetVueComponentTreeTool.php',
    ];

    public function test_ningun_php_de_app_lee_resources_js_en_tiempo_de_ejecucion(): void
    {
        // Cualquier literal 'js/…' o 'resources/js/…' (también el que se pasa luego a resource_path por una constante).
        $patron = '#[\'"](resources/)?js/#';
        $hallazgos = [];
        foreach (Finder::create()->files()->name('*.php')->in(app_path()) as $archivo) {
            if (in_array($archivo->getRelativePathname(), self::HERRAMIENTAS_DE_DESARROLLO, true)) {
                continue;
            }
            if (preg_match($patron, $archivo->getContents())) {
                $hallazgos[] = $archivo->getRelativePathname();
            }
        }

        $this->assertSame([], $hallazgos, 'Estos archivos leen resources/js, que no llega al servidor: '.implode(', ', $hallazgos));
    }

    public function test_los_datos_de_sustancias_controladas_viven_donde_el_despliegue_los_copia(): void
    {
        // resources/views/* es BACKEND en la clasificación del despliegue; resources/js/* es FRONT (solo se compila).
        $this->assertStringStartsWith('views/', ControlledSubstances::DATA_FILE);
        $this->assertFileExists(resource_path(ControlledSubstances::DATA_FILE));
        $this->assertNotEmpty(ControlledSubstances::all());
    }

    public function test_el_frontend_lleva_la_huella_del_mismo_archivo_de_datos(): void
    {
        // Un cambio solo en el JSON no recompila el frontend al desplegar; la huella obliga a tocar el JS también.
        $huella = hash('sha256', (string) file_get_contents(resource_path(ControlledSubstances::DATA_FILE)));
        $js = (string) file_get_contents(resource_path('js/Utils/sustanciasControladas.js'));

        $this->assertStringContainsString($huella, $js, 'Actualiza la huella en resources/js/Utils/sustanciasControladas.js');
        $this->assertStringContainsString("from '../../views/legal/sustancias-controladas-lgs-245.json'", $js);
    }
}
