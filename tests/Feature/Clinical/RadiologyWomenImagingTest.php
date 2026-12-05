<?php

namespace Tests\Feature\Clinical;

use App\Domain\Clinical\Services\MedGemmaRadiologyService;
use App\Http\Requests\Clinical\GenerateRadiologyReportRequest;
use Illuminate\Support\Facades\Validator;
use ReflectionMethod;
use Tests\TestCase;

/**
 * F1 del plan "Imagen de la Mujer":
 * modalidades US/MG aceptadas, prompts especializados BI-RADS y ruteo
 * al endpoint MedGemma 27B cuando está configurado.
 */
class RadiologyWomenImagingTest extends TestCase
{
    private function validate(array $data): \Illuminate\Validation\Validator
    {
        return Validator::make($data, (new GenerateRadiologyReportRequest)->rules());
    }

    public function test_validation_accepts_us_and_mg_and_rejects_unknown(): void
    {
        foreach (['US', 'MG', 'CR', 'CT', 'MR', 'PT'] as $modality) {
            $this->assertTrue(
                $this->validate(['modality' => $modality, 'body_part' => 'mama'])->passes(),
                "La modalidad {$modality} debe ser aceptada."
            );
        }

        $this->assertFalse(
            $this->validate(['modality' => 'XA', 'body_part' => 'mama'])->passes(),
            'Modalidades no soportadas deben rechazarse.'
        );
    }

    public function test_prompt_version_mapping_for_women_imaging(): void
    {
        $service = new MedGemmaRadiologyService;
        $m = new ReflectionMethod($service, 'resolvePromptVersion');
        $m->setAccessible(true);

        // Mastografía siempre es mama, sin importar cómo escriban la región
        $this->assertSame('mg-breast-v1', $m->invoke($service, 'MG', 'mama'));
        $this->assertSame('mg-breast-v1', $m->invoke($service, 'MG', 'bilateral'));

        // US se especializa por región
        $this->assertSame('us-breast-v1', $m->invoke($service, 'US', 'mama'));
        $this->assertSame('us-breast-v1', $m->invoke($service, 'US', 'breast'));
        $this->assertSame('us-obgyn-v1', $m->invoke($service, 'US', 'pelvis'));
        $this->assertSame('us-obgyn-v1', $m->invoke($service, 'US', 'obstétrico'));
        $this->assertSame('us-general-v1', $m->invoke($service, 'US', 'higado'));
    }

    public function test_prompt_templates_exist_with_required_sections(): void
    {
        foreach (['mg-breast-v1', 'us-breast-v1', 'us-obgyn-v1', 'us-general-v1'] as $version) {
            $path = resource_path("prompts/radiology/{$version}.txt");
            $this->assertFileExists($path);

            $content = file_get_contents($path);
            // El parser del service exige estos encabezados exactos
            foreach (['TÉCNICA:', 'HALLAZGOS:', 'IMPRESIÓN:'] as $section) {
                $this->assertStringContainsString($section, $content, "{$version} debe tener {$section}");
            }
        }

        // Los prompts mamarios exigen léxico BI-RADS
        $this->assertStringContainsString('BI-RADS', file_get_contents(resource_path('prompts/radiology/mg-breast-v1.txt')));
        $this->assertStringContainsString('BI-RADS', file_get_contents(resource_path('prompts/radiology/us-breast-v1.txt')));
        // El prompt obstétrico prohíbe inventar biometría (regla de seguridad clínica)
        $this->assertStringContainsString('NO inventes mediciones', file_get_contents(resource_path('prompts/radiology/us-obgyn-v1.txt')));
    }

    public function test_endpoint_routing_prefers_27b_for_mg_and_us_only(): void
    {
        config([
            'services.medgemma.endpoint_id' => 'ep-default',
            'services.medgemma.dedicated_dns' => 'default.dns',
            'services.medgemma.endpoint_27b_id' => 'ep-27b',
            'services.medgemma.dedicated_dns_27b' => '27b.dns',
        ]);

        $service = new MedGemmaRadiologyService;
        $m = new ReflectionMethod($service, 'resolveEndpoint');
        $m->setAccessible(true);

        $this->assertSame(['ep-27b', '27b.dns'], $m->invoke($service, 'MG'));
        $this->assertSame(['ep-27b', '27b.dns'], $m->invoke($service, 'US'));
        $this->assertSame(['ep-default', 'default.dns'], $m->invoke($service, 'CT'));
        $this->assertSame(['ep-default', 'default.dns'], $m->invoke($service, 'CR'));
    }

    public function test_endpoint_routing_falls_back_to_default_without_27b(): void
    {
        config([
            'services.medgemma.endpoint_id' => 'ep-default',
            'services.medgemma.dedicated_dns' => null,
            'services.medgemma.endpoint_27b_id' => '',
            'services.medgemma.dedicated_dns_27b' => null,
        ]);

        $service = new MedGemmaRadiologyService;
        $m = new ReflectionMethod($service, 'resolveEndpoint');
        $m->setAccessible(true);

        $this->assertSame(['ep-default', null], $m->invoke($service, 'MG'));
        $this->assertSame(['ep-default', null], $m->invoke($service, 'US'));
    }

    public function test_mock_mode_handles_us_and_mg_without_crashing(): void
    {
        config(['services.medgemma.mock_enabled' => true]);

        $service = new MedGemmaRadiologyService;
        foreach ([['US', 'mama'], ['MG', 'mama'], ['US', 'pelvis']] as [$modality, $bodyPart]) {
            $result = $service->generateReport($modality, [], $bodyPart, null, '45', 'F');
            $this->assertNotEmpty($result->findings, "Mock de {$modality}/{$bodyPart} debe producir hallazgos.");
            $this->assertNotEmpty($result->impression);
        }
    }
}
