<?php

namespace Tests\Feature\Security;

use App\Models\Consultation;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\User;

/**
 * Cruce de H14 (acceso a consultas, fase 2) con la búsqueda en el servidor de la lista de pendientes
 * (prog/arreglos-chicos), integración del 28-nov-2026: la búsqueda se aplica DENTRO de lo que la autorización deja
 * pasar. Ningún término ensancha la lista: ni el nombre de un paciente de otro médico (aunque el que busca lo vea como
 * invitado), ni el del médico titular ajeno, ni el de un paciente de otro establecimiento. Datos ficticios.
 */
class AccesoConsultasPendientesBusquedaTest extends AccesoConsultasTestCase
{
    private Consultation $pendienteDeA;

    private Consultation $pendienteDeB;

    private User $enfermera;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enfermera = $this->usuario('enfermera-a', 'Enfermería', $this->orgA);

        // Pendiente de la médica A, sobre una paciente que B ve como invitado (pivote guest de AccesoConsultasTestCase).
        $this->doctorA->update(['first_name' => 'Hortensia', 'paternal_last_name' => 'Titularajena']);
        $this->paciente->update(['first_name' => 'Ximena', 'paternal_last_name' => 'Cruceajeno']);
        $this->pendienteDeA = $this->nuevaConsulta($this->enfermera, $this->doctorA, ['created_by' => $this->enfermera->id, 'is_approved' => false]);

        // Pendiente propio de B, para comprobar que su búsqueda sí funciona.
        $doctorB = Doctor::factory()->create(['organization_id' => $this->orgA->id, 'user_id' => $this->medicoB->id]);
        $pacienteB = Patient::factory()->create([
            'organization_id' => $this->orgA->id, 'created_by_user_id' => $this->medicoB->id,
            'first_name' => 'Rodrigo', 'paternal_last_name' => 'Propiodeb',
        ]);
        $pacienteB->doctors()->attach($this->medicoB->id, ['role' => 'owner', 'access_granted_at' => now()]);
        $this->pendienteDeB = $this->nuevaConsulta($this->enfermera, $doctorB, ['created_by' => $this->enfermera->id, 'is_approved' => false], $pacienteB);

        // Otro establecimiento: paciente con el mismo nombre que la de A, con su pendiente.
        $doctorZ = Doctor::factory()->create(['organization_id' => $this->orgZ->id, 'user_id' => $this->medicoZ->id]);
        $pacienteZ = Patient::factory()->create([
            'organization_id' => $this->orgZ->id, 'created_by_user_id' => $this->medicoZ->id,
            'first_name' => 'Ximena', 'paternal_last_name' => 'Cruceajeno',
        ]);
        $enfermeraZ = $this->usuario('enfermera-z', 'Enfermería', $this->orgZ);
        $this->nuevaConsulta($enfermeraZ, $doctorZ, ['created_by' => $enfermeraZ->id, 'is_approved' => false], $pacienteZ);
    }

    /** @return list<int> ids de la lista de pendientes que ve $user al buscar $termino */
    private function pendientes(User $user, string $termino): array
    {
        $ids = [];
        $this->actingAs($user)
            ->get(route('v2.consultations.pending-approval', ['search' => $termino]))
            ->assertOk()
            ->assertInertia(function ($page) use (&$ids) {
                $ids = array_column($page->toArray()['props']['pendingConsultations']['data'], 'id');
            });

        return $ids;
    }

    public function test_buscar_el_nombre_de_un_paciente_de_otro_medico_o_de_otro_establecimiento_no_devuelve_nada(): void
    {
        $this->assertSame([], $this->pendientes($this->medicoB, 'Ximena Cruceajeno'));
        $this->assertSame([], $this->pendientes($this->medicoB, 'Cruceajeno'));
    }

    public function test_buscar_el_nombre_del_medico_titular_ajeno_no_devuelve_nada(): void
    {
        $this->assertSame([], $this->pendientes($this->medicoB, 'Hortensia Titularajena'));
    }

    public function test_la_busqueda_si_encuentra_lo_propio(): void
    {
        $this->assertSame([$this->pendienteDeB->id], $this->pendientes($this->medicoB, 'Rodrigo Propiodeb'));
        // Y la titular encuentra el suyo por el nombre de su paciente, sin el homónimo del otro establecimiento.
        $this->assertSame([$this->pendienteDeA->id], $this->pendientes($this->medicaA, 'Ximena Cruceajeno'));
    }

    public function test_sin_registro_de_medico_ninguna_busqueda_abre_la_lista(): void
    {
        // Con el permiso de aprobar (rol Médico) pero sin registro Doctor: la lista queda vacía busque lo que busque.
        $sinRegistro = $this->usuario('medico-sin-registro', 'Médico', $this->orgA);
        $this->assertSame([], $this->pendientes($sinRegistro, 'Ximena'));
        $this->assertSame([], $this->pendientes($sinRegistro, 'Rodrigo'));
        $this->assertSame([], $this->pendientes($sinRegistro, 'Hortensia'));

        // Enfermería no tiene el permiso de aprobar: ni siquiera abre la lista, con o sin búsqueda.
        $this->actingAs($this->enfermera)
            ->get(route('v2.consultations.pending-approval', ['search' => 'Ximena']))
            ->assertForbidden();
    }

    public function test_super_admin_no_alcanza_otro_establecimiento_buscando(): void
    {
        $superA = $this->usuario('super-a', 'Super Admin', $this->orgA);
        $superA->givePermissionTo('aprobar consulta enfermeria');

        $this->assertSame([$this->pendienteDeA->id], $this->pendientes($superA, 'Ximena Cruceajeno'));
    }
}
