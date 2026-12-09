<?php

namespace Tests\Feature\Security;

use Inertia\Testing\AssertableInertia;

/**
 * GET /clinical/patients/{p}/consultations y /v2/patients/{p}/consultations mandaban todas las consultas del
 * paciente con su contenido completo (motivo, SOAP) a un médico invitado sin view_all_consultations, que según la
 * regla del expediente solo ve las que escribió. Datos ficticios.
 *
 * Base: medicaA titular con view_all; medicoB invitado (guest) con view_all = false; consulta de medicaA con SOAP.
 */
class ListaConsultasSinVerTodoTest extends AccesoConsultasTestCase
{
    private const RUTAS = ['clinical.patients.consultations.index', 'v2.patients.consultations.index'];

    /** @return list<int> */
    private function idsQueVe($user, string $ruta): array
    {
        $ids = [];
        $this->actingAs($user)->get(route($ruta, $this->paciente))->assertOk()
            ->assertInertia(function (AssertableInertia $page) use (&$ids) {
                $ids = collect($page->toArray()['props']['consultations'])->pluck('id')->map(fn ($id) => (int) $id)->all();
            });

        return $ids;
    }

    public function test_el_invitado_sin_ver_todo_no_recibe_las_consultas_que_no_escribio(): void
    {
        foreach (self::RUTAS as $ruta) {
            $this->assertNotContains($this->consulta->id, $this->idsQueVe($this->medicoB, $ruta), "{$ruta} le mandó la consulta ajena.");
        }
    }

    public function test_el_contenido_clinico_ajeno_no_viaja_en_la_respuesta(): void
    {
        foreach (self::RUTAS as $ruta) {
            $this->actingAs($this->medicoB)->get(route($ruta, $this->paciente))->assertOk()->assertDontSee(self::SOAP);
        }
    }

    public function test_el_invitado_sigue_viendo_las_consultas_que_el_escribio(): void
    {
        $propia = $this->nuevaConsulta($this->medicoB, null, ['subjective' => 'Nota propia ficticia']);

        foreach (self::RUTAS as $ruta) {
            $this->assertSame([$propia->id], $this->idsQueVe($this->medicoB, $ruta));
        }
    }

    public function test_la_titular_y_el_invitado_con_ver_todo_siguen_viendo_todas(): void
    {
        $propiaDeB = $this->nuevaConsulta($this->medicoB, null);
        $this->paciente->doctors()->updateExistingPivot($this->medicoB->id, [
            'permissions' => json_encode(['view_all_consultations' => true]),
        ]);

        foreach (self::RUTAS as $ruta) {
            $deA = $this->idsQueVe($this->medicaA, $ruta);
            $this->assertContains($this->consulta->id, $deA);
            $this->assertContains($propiaDeB->id, $deA);

            $deB = $this->idsQueVe($this->medicoB, $ruta);
            $this->assertContains($this->consulta->id, $deB);
            $this->assertContains($propiaDeB->id, $deB);
        }
    }

    public function test_el_administrador_del_establecimiento_sigue_viendo_todas(): void
    {
        $adminA = $this->usuario('lista-admin-a', 'Administrador', $this->orgA);

        $this->assertContains($this->consulta->id, $this->idsQueVe($adminA, 'v2.patients.consultations.index'));
    }
}
