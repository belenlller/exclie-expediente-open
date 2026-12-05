<?php

namespace Tests\Feature\Security;

use App\Models\ConsultationImage;
use App\Models\Patient;
use Illuminate\Support\Facades\Storage;

/**
 * H6 (verificación de acceso a consultas, 2026-11-28): GET /clinical/consultations/{c}/legacy-image/{archivo} servía
 * cualquier archivo del directorio plano driveg/ del sistema anterior (fotos de consulta de todos los pacientes) con
 * tal de tener acceso a la consulta de la URL. Ahora el archivo tiene que estar registrado en esa consulta.
 */
class AccesoConsultasImagenLegacyTest extends AccesoConsultasTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('legacy_v1');
        Storage::disk('legacy_v1')->put('driveg/DSC09785.jpg', 'jpeg-ficticio-de-otro-paciente');
        Storage::disk('legacy_v1')->put('driveg/DSC00001.jpg', 'jpeg-ficticio-propio');
        Storage::disk('legacy_v1')->put('driveg/63f7f68f05679.PNG', 'png-ficticio-propio');
        ConsultationImage::create([
            'consultation_id' => $this->consulta->id, 'path' => 'legacy/DSC09785', 'legacy_drive_filename' => 'DSC09785.jpg',
        ]);
    }

    public function test_h6_un_medico_de_otra_organizacion_no_baja_la_foto_de_otro_paciente_por_su_consulta(): void
    {
        $pacienteZ = Patient::factory()->create(['organization_id' => $this->orgZ->id, 'created_by_user_id' => $this->medicoZ->id]);
        $pacienteZ->doctors()->attach($this->medicoZ->id, ['role' => 'owner', 'access_granted_at' => now()]);
        $consultaZ = $this->nuevaConsulta($this->medicoZ, null, [], $pacienteZ);

        $this->actingAs($this->medicoZ)
            ->get(route('clinical.consultations.legacy-image', [$consultaZ, 'DSC09785.jpg']))
            ->assertNotFound();
    }

    public function test_h6_la_misma_medica_no_baja_la_foto_de_un_paciente_por_la_consulta_de_otro(): void
    {
        $otroPaciente = Patient::factory()->create(['organization_id' => $this->orgA->id, 'created_by_user_id' => $this->medicaA->id]);
        $otroPaciente->doctors()->attach($this->medicaA->id, ['role' => 'owner', 'access_granted_at' => now()]);
        $consultaOtro = $this->nuevaConsulta($this->medicaA, $this->doctorA, [], $otroPaciente);

        $this->actingAs($this->medicaA)
            ->get(route('clinical.consultations.legacy-image', [$consultaOtro, 'DSC09785.jpg']))
            ->assertNotFound();
    }

    public function test_h6_un_archivo_que_no_esta_registrado_en_ninguna_consulta_no_se_sirve(): void
    {
        Storage::disk('legacy_v1')->put('driveg/HUERFANO.jpg', 'jpeg-ficticio');

        $this->actingAs($this->medicaA)
            ->get(route('clinical.consultations.legacy-image', [$this->consulta, 'HUERFANO.jpg']))
            ->assertNotFound();
    }

    /** Regla del encargo: el archivo es de esa consulta o de ese paciente (al que el usuario ya tiene acceso). */
    public function test_h6_con_acceso_al_paciente_la_foto_de_otra_consulta_del_mismo_paciente_si_se_sirve(): void
    {
        $consultaB = $this->nuevaConsulta($this->medicoB, null);

        $this->actingAs($this->medicoB)
            ->get(route('clinical.consultations.legacy-image', [$consultaB, 'DSC09785.jpg']))
            ->assertOk();
    }

    public function test_h6_la_foto_registrada_en_la_consulta_si_se_sirve(): void
    {
        $nueva = $this->nuevaConsulta($this->medicaA, $this->doctorA);
        ConsultationImage::create(['consultation_id' => $nueva->id, 'path' => 'legacy/DSC00001', 'legacy_drive_filename' => 'DSC00001.jpg']);
        ConsultationImage::create(['consultation_id' => $nueva->id, 'path' => 'legacy/63f7f68f05679.PNG']);

        $this->actingAs($this->medicaA)
            ->get(route('clinical.consultations.legacy-image', [$nueva, 'DSC00001.jpg']))
            ->assertOk();
        $this->actingAs($this->medicaA)
            ->get(route('clinical.consultations.legacy-image', [$nueva, '63f7f68f05679.PNG']))
            ->assertOk();
        $this->actingAs($this->medicaA)
            ->get(route('clinical.consultations.legacy-image', [$this->consulta, 'DSC09785.jpg']))
            ->assertOk();
    }

    public function test_h6_la_url_que_arma_el_modelo_es_la_que_se_sirve(): void
    {
        $img = ConsultationImage::where('consultation_id', $this->consulta->id)->firstOrFail();

        $this->actingAs($this->medicaA)->get($img->url)->assertOk();
    }
}
