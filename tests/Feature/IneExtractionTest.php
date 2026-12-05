<?php

namespace Tests\Feature;

use App\Domain\Identity\Services\ExtractIneDataService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Flujo INE → ficha: el endpoint extrae datos con IA (servicio mockeado),
 * normaliza contra la CURP y nunca persiste la imagen.
 */
class IneExtractionTest extends TestCase
{
    use RefreshDatabase;

    private function makeAuthorizedUser(): User
    {
        Permission::findOrCreate('crear pacientes', 'web');

        $user = User::factory()->create(['is_onboarding_complete' => true, 'is_active' => true]);
        $user->givePermissionTo('crear pacientes');

        return $user;
    }

    private function seedChihuahua(): int
    {
        return DB::table('mx_states')->insertGetId([
            'name' => 'Chihuahua',
            'curp_code' => 'CH',
            'inegi_code' => '08',
        ]);
    }

    private function mockExtractor(array $result): void
    {
        $this->mock(ExtractIneDataService::class, function ($mock) use ($result) {
            $mock->shouldReceive('extract')->once()->andReturn($result);
        });
    }

    private function baseExtraction(array $overrides = []): array
    {
        return array_merge([
            'is_identity_document' => true,
            'document_type' => 'INE',
            'curp' => 'XAXX900115HCHXXX02',
            'clave_elector' => 'PGRRJN90011508H100',
            'first_name' => 'JUAN',
            'paternal_last_name' => 'PEREZ',
            'maternal_last_name' => 'GARCIA',
            'birth_date' => '1990-01-15',
            'sex' => 'M',
            'address' => [
                'street' => 'C FRANCISCO VILLA',
                'ext_number' => '123',
                'int_number' => null,
                'neighborhood' => 'CENTRO',
                'postal_code' => '31000',
                'municipality' => 'CHIHUAHUA',
                'state' => 'CHIHUAHUA',
            ],
            'confidence' => 0.95,
        ], $overrides);
    }

    public function test_requiere_autenticacion(): void
    {
        $response = $this->post(route('v2.identity.ine.extract'), [
            'photo' => UploadedFile::fake()->image('ine.jpg'),
        ]);

        $response->assertRedirect();
    }

    public function test_rechaza_usuario_sin_permiso_crear_pacientes(): void
    {
        $user = User::factory()->create(['is_onboarding_complete' => true, 'is_active' => true]);

        $response = $this->actingAs($user)->postJson(route('v2.identity.ine.extract'), [
            'photo' => UploadedFile::fake()->image('ine.jpg'),
        ]);

        $response->assertForbidden();
    }

    public function test_extrae_y_normaliza_datos_del_ine(): void
    {
        $stateId = $this->seedChihuahua();
        $this->mockExtractor($this->baseExtraction());

        $response = $this->actingAs($this->makeAuthorizedUser())
            ->postJson(route('v2.identity.ine.extract'), [
                'photo' => UploadedFile::fake()->image('ine.jpg'),
            ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.curp', 'XAXX900115HCHXXX02')
            ->assertJsonPath('data.first_name', 'JUAN')
            ->assertJsonPath('data.sex', 'M')
            ->assertJsonPath('data.birth_date', '1990-01-15')
            // Estado de nacimiento derivado del código CURP (CH → Chihuahua)
            ->assertJsonPath('data.birth_state_id', $stateId)
            // Estado del domicilio mapeado por nombre (case/acentos-insensible)
            ->assertJsonPath('data.address_state_id', $stateId)
            ->assertJsonPath('data.address_postal_code', '31000');
    }

    public function test_la_curp_manda_sobre_el_ocr_en_sexo_y_fecha(): void
    {
        $this->seedChihuahua();
        // OCR leyó mal: sexo F y fecha distinta; la CURP dice hombre nacido 1990-01-15.
        $this->mockExtractor($this->baseExtraction([
            'sex' => 'F',
            'birth_date' => '1991-01-15',
        ]));

        $response = $this->actingAs($this->makeAuthorizedUser())
            ->postJson(route('v2.identity.ine.extract'), [
                'photo' => UploadedFile::fake()->image('ine.jpg'),
            ]);

        $response->assertOk()
            ->assertJsonPath('data.sex', 'M')
            ->assertJsonPath('data.birth_date', '1990-01-15');

        $this->assertNotEmpty($response->json('warnings'));
    }

    public function test_curp_ilegible_no_bloquea_el_resto_de_los_datos(): void
    {
        $this->seedChihuahua();
        $this->mockExtractor($this->baseExtraction(['curp' => 'XXXX-INVALIDA']));

        $response = $this->actingAs($this->makeAuthorizedUser())
            ->postJson(route('v2.identity.ine.extract'), [
                'photo' => UploadedFile::fake()->image('ine.jpg'),
            ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.first_name', 'JUAN')
            ->assertJsonMissingPath('data.curp');
    }

    public function test_imagen_que_no_es_ine_devuelve_mensaje_claro(): void
    {
        $this->mockExtractor([
            'is_identity_document' => false,
            'document_type' => null,
            'curp' => null,
            'clave_elector' => null,
            'first_name' => null,
            'paternal_last_name' => null,
            'maternal_last_name' => null,
            'birth_date' => null,
            'sex' => null,
            'address' => null,
            'confidence' => 0.2,
        ]);

        $response = $this->actingAs($this->makeAuthorizedUser())
            ->postJson(route('v2.identity.ine.extract'), [
                'photo' => UploadedFile::fake()->image('ine.jpg'),
            ]);

        $response->assertOk()->assertJsonPath('success', false);
    }

    public function test_rechaza_archivos_que_no_son_imagen(): void
    {
        $response = $this->actingAs($this->makeAuthorizedUser())
            ->postJson(route('v2.identity.ine.extract'), [
                'photo' => UploadedFile::fake()->create('doc.pdf', 100, 'application/pdf'),
            ]);

        $response->assertUnprocessable();
    }
}
