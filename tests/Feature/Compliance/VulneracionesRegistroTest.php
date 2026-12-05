<?php

namespace Tests\Feature\Compliance;

use App\Domain\Privacy\Services\SecurityIncidentNoticeComposer;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\SecurityIncident;
use App\Models\SecurityIncidentEvent;
use App\Models\SecurityIncidentNotice;
use App\Models\SecurityIncidentOrganization;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use LogicException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Registro de vulneraciones de seguridad (LFPDPPP DOF 20-mar-2025, art. 19): solo Super Admin lo ve y lo cambia, la
 * bitácora guarda cada cambio y no se borra nada, los avisos se generan con la plantilla y el envío lo registra una
 * persona (el sistema no manda nada). Datos 100 % ficticios.
 */
class VulneracionesRegistroTest extends TestCase
{
    use RefreshDatabase;

    private const OTHER_ROLES = ['Médico', 'Administrador', 'Asistente', 'Enfermería', 'Recepción', 'Paciente'];

    private Organization $org;

    private Organization $org2;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => 'null']);
        $this->withoutVite();
        Carbon::setTestNow(Carbon::parse('2026-11-28 18:00:00', 'UTC'));
        foreach (array_merge(['Super Admin'], self::OTHER_ROLES) as $rol) {
            Role::findOrCreate($rol, 'web');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->org = Organization::create(['name' => 'Consultorio Ficticio Norte', 'slug' => 'vul-n-'.uniqid(), 'status' => 'active', 'timezone' => 'America/Chihuahua']);
        $this->org2 = Organization::create(['name' => 'Clínica Ficticia Sur', 'slug' => 'vul-s-'.uniqid(), 'status' => 'active', 'timezone' => 'America/Mexico_City']);
        $this->admin = $this->user('Super Admin');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(string $role): User
    {
        $user = User::factory()->create([
            'current_organization_id' => $this->org->id, 'is_active' => true, 'is_onboarding_complete' => true,
            'password_changed_at' => now(),
        ]);
        $user->assignRole($role);
        $user->organizations()->attach($this->org->id);

        return $user;
    }

    private function payload(array $over = []): array
    {
        return $over + [
            'title' => 'Respaldo copiado a un equipo no autorizado',
            'type' => 'unauthorized_copy',
            'detected_at' => '2026-11-28T09:30',
            'occurred_at' => '2026-11-27T22:15',
            'description' => 'Un respaldo de la base quedó en una carpeta compartida sin contraseña durante unas horas.',
            'data_categories' => ['identification', 'health'],
            'establishments' => [
                ['organization_id' => $this->org->id, 'affected_patients_count' => 120],
                ['organization_id' => $this->org2->id, 'affected_patients_count' => 35],
            ],
            'affected_staff_count' => 4,
            'counts_are_estimates' => true,
            'containment_measures' => 'Se retiró la carpeta compartida y se cambiaron las llaves del respaldo.',
            'holder_summary' => 'Una copia de seguridad con datos de tu expediente quedó unas horas en un lugar sin la protección debida.',
            'holder_recommendations' => 'Desconfía de llamadas o mensajes que pidan tus datos a nombre de tu médico.',
            'post_review' => '',
        ];
    }

    private function createIncident(array $over = []): SecurityIncident
    {
        $this->actingAs($this->admin)->post(route('c26.incidents.store'), $this->payload($over))->assertSessionHasNoErrors()->assertRedirect();

        return SecurityIncident::query()->latest('id')->firstOrFail();
    }

    // ── Acceso ──────────────────────────────────────────────────────────────────────────────────────────────────────

    public function test_sin_sesion_no_se_ve_el_registro(): void
    {
        $this->get(route('c26.incidents.index'))->assertRedirect(route('login'));
        $this->post(route('c26.incidents.store'), $this->payload())->assertRedirect(route('login'));
        $this->assertSame(0, SecurityIncident::count());
    }

    public function test_sin_sesion_ninguna_ruta_del_registro_lee_ni_escribe(): void
    {
        $incident = $this->createIncident();
        $this->actingAs($this->admin)->post(route('c26.incidents.notices.store', $incident), [
            'audience' => 'establishment', 'organization_id' => $this->org->id, 'contact' => 'privacidad@ejemplo.test',
        ])->assertSessionHasNoErrors();
        $notice = SecurityIncidentNotice::firstOrFail();
        $eventsBefore = SecurityIncidentEvent::count();
        $this->app['auth']->forgetGuards();

        $login = route('login');
        $this->get(route('c26.incidents.index'))->assertRedirect($login);
        $this->get(route('c26.incidents.show', $incident))->assertRedirect($login);
        $this->patch(route('c26.incidents.update', $incident), $this->payload(['title' => 'Cambio sin sesión']))->assertRedirect($login);
        $this->post(route('c26.incidents.status', $incident), ['status' => 'contained'])->assertRedirect($login);
        $this->post(route('c26.incidents.significance', $incident), ['significance' => 'no', 'factors' => [], 'reason' => 'x'])->assertRedirect($login);
        $this->post(route('c26.incidents.note', $incident), ['note' => 'x'])->assertRedirect($login);
        $this->post(route('c26.incidents.notices.store', $incident), ['audience' => 'patient', 'contact' => 'x@example.test'])->assertRedirect($login);
        $this->post(route('c26.incidents.notices.delivery', [$incident, $notice]), [
            'sent_at' => '2026-11-28T10:00', 'channel' => 'email', 'note' => 'x',
        ])->assertRedirect($login);
        // Por JSON (como lo pediría un cliente de API) tampoco: 401, sin datos.
        $this->getJson(route('c26.incidents.show', $incident))->assertUnauthorized()->assertJsonMissing(['title' => $incident->title]);

        $this->assertSame('Respaldo copiado a un equipo no autorizado', $incident->fresh()->title);
        $this->assertSame(SecurityIncident::STATUS_OPEN, $incident->fresh()->status);
        $this->assertSame($eventsBefore, SecurityIncidentEvent::count());
        $this->assertSame(1, SecurityIncidentNotice::count());
        $this->assertFalse($notice->fresh()->isSent());
    }

    public function test_ningun_rol_distinto_de_super_admin_ve_crea_ni_cambia_incidentes(): void
    {
        $incident = $this->createIncident();
        $notice = $this->actingAs($this->admin)->post(route('c26.incidents.notices.store', $incident), [
            'audience' => 'establishment', 'organization_id' => $this->org->id, 'contact' => 'privacidad@ejemplo.test',
        ]);
        $notice = SecurityIncidentNotice::firstOrFail();
        $eventsBefore = SecurityIncidentEvent::count();

        foreach (self::OTHER_ROLES as $role) {
            $user = $this->user($role);
            $this->actingAs($user)->get(route('c26.incidents.index'))->assertForbidden();
            $this->actingAs($user)->get(route('c26.incidents.show', $incident))->assertForbidden();
            $this->actingAs($user)->post(route('c26.incidents.store'), $this->payload(['title' => 'Intento '.$role]))->assertForbidden();
            $this->actingAs($user)->patch(route('c26.incidents.update', $incident), $this->payload(['title' => 'Cambio '.$role]))->assertForbidden();
            $this->actingAs($user)->post(route('c26.incidents.status', $incident), ['status' => 'closed'])->assertForbidden();
            $this->actingAs($user)->post(route('c26.incidents.significance', $incident), ['significance' => 'no', 'factors' => [], 'reason' => 'x'])->assertForbidden();
            $this->actingAs($user)->post(route('c26.incidents.note', $incident), ['note' => 'x'])->assertForbidden();
            $this->actingAs($user)->post(route('c26.incidents.notices.store', $incident), ['audience' => 'patient', 'contact' => 'x@example.test'])->assertForbidden();
            $this->actingAs($user)->post(route('c26.incidents.notices.delivery', [$incident, $notice]), [
                'sent_at' => '2026-11-28T10:00', 'channel' => 'email', 'note' => 'x',
            ])->assertForbidden();
        }

        $incident->refresh();
        $this->assertSame('Respaldo copiado a un equipo no autorizado', $incident->title);
        $this->assertSame(SecurityIncident::STATUS_OPEN, $incident->status);
        $this->assertSame(1, SecurityIncident::count());
        $this->assertSame($eventsBefore, SecurityIncidentEvent::count());
        $this->assertFalse($notice->fresh()->isSent());
    }

    public function test_la_policy_solo_autoriza_a_super_admin_y_nadie_borra(): void
    {
        $incident = $this->createIncident();
        $this->assertTrue($this->admin->can('viewAny', SecurityIncident::class));
        $this->assertTrue($this->admin->can('update', $incident));
        $this->assertFalse($this->admin->can('delete', $incident));
        foreach (self::OTHER_ROLES as $role) {
            $user = $this->user($role);
            $this->assertFalse($user->can('viewAny', SecurityIncident::class), $role);
            $this->assertFalse($user->can('view', $incident), $role);
            $this->assertFalse($user->can('create', SecurityIncident::class), $role);
            $this->assertFalse($user->can('update', $incident), $role);
        }
    }

    public function test_no_hay_ruta_para_borrar_y_el_modelo_lo_impide(): void
    {
        $incident = $this->createIncident();
        $this->actingAs($this->admin)->delete('/v2/admin/vulneraciones/'.$incident->uuid)->assertStatus(405);

        $this->expectException(LogicException::class);
        $incident->delete();
    }

    public function test_la_bitacora_es_de_solo_insercion(): void
    {
        $incident = $this->createIncident();
        $event = SecurityIncidentEvent::firstOrFail();

        try {
            $event->update(['note' => 'reescrita']);
            $this->fail('La bitácora no debe actualizarse.');
        } catch (LogicException) {
        }
        try {
            $event->delete();
            $this->fail('La bitácora no debe borrarse.');
        } catch (LogicException) {
        }
        $this->assertNull($event->fresh()->note);
        $this->assertSame(1, $incident->events()->count());
    }

    public function test_ni_un_delete_directo_en_la_base_se_lleva_la_bitacora_ni_los_avisos(): void
    {
        $incident = $this->createIncident();
        $this->actingAs($this->admin)->post(route('c26.incidents.notices.store', $incident), [
            'audience' => 'establishment', 'organization_id' => $this->org->id, 'contact' => 'privacidad@ejemplo.test',
        ])->assertSessionHasNoErrors();

        // Un DELETE sin pasar por el modelo (sin sus eventos) lo frenan las llaves RESTRICT de la base.
        try {
            DB::table('security_incidents')->where('id', $incident->id)->delete();
            $this->fail('La base no debe dejar borrar una vulneración con bitácora.');
        } catch (QueryException) {
        }
        $this->assertSame(1, SecurityIncident::count());
        $this->assertSame(2, $incident->events()->count());
        $this->assertSame(1, SecurityIncidentNotice::count());
        $this->assertSame(2, SecurityIncidentOrganization::where('security_incident_id', $incident->id)->count());

        $this->expectException(LogicException::class);
        SecurityIncidentOrganization::firstOrFail()->delete();
    }

    public function test_quitar_un_establecimiento_no_borra_su_fila_y_puede_volver(): void
    {
        $incident = $this->createIncident();
        $this->actingAs($this->admin)->patch(route('c26.incidents.update', $incident), $this->payload([
            'establishments' => [['organization_id' => $this->org->id, 'affected_patients_count' => 120]],
        ]))->assertSessionHasNoErrors();

        $quitado = SecurityIncidentOrganization::where('security_incident_id', $incident->id)->where('organization_id', $this->org2->id)->firstOrFail();
        $this->assertNotNull($quitado->removed_at);
        $this->assertSame(35, $quitado->affected_patients_count);
        $this->assertSame([$this->org->id], $incident->fresh()->establishments->pluck('organization_id')->all());
        $this->assertSame(120, $incident->fresh()->affectedPatientsTotal());
        // Un establecimiento quitado ya no recibe avisos.
        $this->actingAs($this->admin)->post(route('c26.incidents.notices.store', $incident), [
            'audience' => 'establishment', 'organization_id' => $this->org2->id, 'contact' => 'privacidad@ejemplo.test',
        ])->assertSessionHasErrors('organization_id');

        $this->actingAs($this->admin)->patch(route('c26.incidents.update', $incident), $this->payload([
            'establishments' => [
                ['organization_id' => $this->org->id, 'affected_patients_count' => 120],
                ['organization_id' => $this->org2->id, 'affected_patients_count' => 40],
            ],
        ]))->assertSessionHasNoErrors();
        $this->assertNull($quitado->fresh()->removed_at);
        $this->assertSame(40, $quitado->fresh()->affected_patients_count);
        $this->assertSame(2, SecurityIncidentOrganization::where('security_incident_id', $incident->id)->count());
        $this->assertSame(2, $incident->events()->where('event', 'updated')->count());
    }

    // ── Registro ────────────────────────────────────────────────────────────────────────────────────────────────────

    public function test_super_admin_registra_una_vulneracion_con_folio_cuentas_y_bitacora(): void
    {
        $incident = $this->createIncident();

        $this->assertMatchesRegularExpression('/^VUL-2026-\d{4}$/', $incident->folio);
        $this->assertSame(SecurityIncident::STATUS_OPEN, $incident->status);
        $this->assertSame('pending', $incident->significance);
        // Hora capturada en la zona de la organización (Chihuahua, UTC-6) y guardada en UTC.
        $this->assertSame('2026-11-28 15:30:00', $incident->detected_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-28 04:15:00', $incident->occurred_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame(['identification', 'health'], $incident->data_categories);
        $this->assertSame(155, $incident->affectedPatientsTotal());
        $this->assertSame(4, $incident->affected_staff_count);
        $this->assertEqualsCanonicalizing(
            ['Consultorio Ficticio Norte', 'Clínica Ficticia Sur'],
            $incident->establishments->pluck('organization_name')->all(),
        );

        $created = $incident->events()->firstOrFail();
        $this->assertSame('created', $created->event);
        $this->assertSame($this->admin->id, $created->user_id);
        $this->assertSame([null, 'Respaldo copiado a un equipo no autorizado'], $created->changes['title']);
        $this->assertArrayHasKey('establishments', $created->changes);
    }

    public function test_cada_cambio_queda_en_la_bitacora_con_el_valor_anterior(): void
    {
        $incident = $this->createIncident();
        $this->actingAs($this->admin)->patch(route('c26.incidents.update', $incident), $this->payload([
            'title' => 'Respaldo expuesto en carpeta compartida',
            'data_categories' => ['identification', 'health', 'contact'],
            'establishments' => [['organization_id' => $this->org->id, 'affected_patients_count' => 130]],
        ]))->assertSessionHasNoErrors();

        $event = $incident->events()->where('event', 'updated')->firstOrFail();
        $this->assertSame(['Respaldo copiado a un equipo no autorizado', 'Respaldo expuesto en carpeta compartida'], $event->changes['title']);
        $this->assertSame([['identification', 'health'], ['identification', 'health', 'contact']], $event->changes['data_categories']);
        [$before, $after] = $event->changes['establishments'];
        $this->assertCount(2, $before);
        $this->assertSame(['Consultorio Ficticio Norte (#'.$this->org->id.')' => 130], $after);
        $this->assertArrayNotHasKey('description', $event->changes);

        // Guardar sin cambios no ensucia la bitácora.
        $this->actingAs($this->admin)->patch(route('c26.incidents.update', $incident), $this->payload([
            'title' => 'Respaldo expuesto en carpeta compartida',
            'data_categories' => ['identification', 'health', 'contact'],
            'establishments' => [['organization_id' => $this->org->id, 'affected_patients_count' => 130]],
        ]))->assertSessionHasNoErrors();
        $this->assertSame(1, $incident->events()->where('event', 'updated')->count());
    }

    public function test_los_textos_rechazan_curp_y_telefonos_y_las_fechas_futuras(): void
    {
        $this->actingAs($this->admin)->post(route('c26.incidents.store'), $this->payload([
            'description' => 'Afectó a la persona con CURP XEXX010101HNEXXXA4.',
            'holder_summary' => 'Llama al 614 555 0000',
            'detected_at' => '2026-12-05T10:00',
            'occurred_at' => '2026-12-06T10:00',
            'data_categories' => ['inventada'],
        ]))->assertSessionHasErrors(['description', 'holder_summary', 'detected_at', 'occurred_at', 'data_categories.0']);

        $this->actingAs($this->admin)->post(route('c26.incidents.store'), $this->payload([
            'detected_at' => '2026-11-28T09:30',
            'occurred_at' => '2026-11-28T10:30',
        ]))->assertSessionHasErrors(['occurred_at']);

        $this->assertSame(0, SecurityIncident::count());
    }

    public function test_la_pantalla_no_lleva_datos_de_pacientes_ni_clinicos(): void
    {
        Patient::factory()->create(['organization_id' => $this->org->id, 'first_name' => 'Zacarías', 'paternal_last_name' => 'Quintanar', 'curp' => 'XEXX010101HNEXXXA4']);
        $incident = $this->createIncident();

        $response = $this->actingAs($this->admin)->get(route('c26.incidents.show', $incident))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('V2/Privacy/Incidents/Show')
                ->where('incident.folio', $incident->folio)
                ->where('incident.affected_patients_total', 155)
                ->has('incident.establishments', 2)
                ->has('events', 1));

        $page = $response->viewData('page');
        $json = json_encode($page['props'], JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('Zacarías', $json);
        $this->assertStringNotContainsString('Quintanar', $json);
        $this->assertStringNotContainsString('XEXX010101HNEXXXA4', $json);
        foreach (['patient_id', 'patient_name', 'soap', 'diagnos', 'consultation'] as $clinical) {
            $this->assertStringNotContainsStringIgnoringCase($clinical, json_encode(array_keys($page['props']['incident'])));
        }

        $this->actingAs($this->admin)->get(route('c26.incidents.index'))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('V2/Privacy/Incidents/Index')->has('incidents', 1)
                ->where('incidents.0.uuid', $incident->uuid));
    }

    // ── Afectación, cierre y avisos ─────────────────────────────────────────────────────────────────────────────────

    public function test_cerrar_exige_decision_revision_posterior_y_avisos_enviados(): void
    {
        Notification::fake();
        Mail::fake();
        $incident = $this->createIncident();

        $this->actingAs($this->admin)->post(route('c26.incidents.status', $incident), ['status' => 'closed'])->assertSessionHasErrors('status');

        $this->actingAs($this->admin)->post(route('c26.incidents.significance', $incident), [
            'significance' => 'yes', 'factors' => ['sensitive_data', 'confirmed_access'],
            'reason' => 'Hay datos de salud y la carpeta estuvo abierta a terceros.',
        ])->assertSessionHasNoErrors();
        $incident->refresh();
        $this->assertSame('yes', $incident->significance);
        $this->assertSame($this->admin->id, $incident->significance_decided_by);
        $this->assertSame(['pending', 'yes'], $incident->events()->where('event', 'significance_decided')->firstOrFail()->changes['significance']);

        $this->actingAs($this->admin)->patch(route('c26.incidents.update', $incident), $this->payload([
            'post_review' => 'Causa: carpeta compartida sin contraseña. Se quitaron los permisos y se revisa cada semana.',
        ]))->assertSessionHasNoErrors();

        // Afecta de forma significativa y no hay aviso a pacientes: no cierra.
        $this->actingAs($this->admin)->post(route('c26.incidents.status', $incident), ['status' => 'closed'])->assertSessionHasErrors('status');

        $this->actingAs($this->admin)->post(route('c26.incidents.notices.store', $incident), [
            'audience' => 'patient', 'organization_id' => $this->org->id, 'contact' => 'privacidad@ejemplo.test',
        ])->assertSessionHasNoErrors();
        $notice = SecurityIncidentNotice::firstOrFail();

        // Generado pero sin envío registrado: no cierra.
        $this->actingAs($this->admin)->post(route('c26.incidents.status', $incident), ['status' => 'closed'])->assertSessionHasErrors('status');

        $this->actingAs($this->admin)->post(route('c26.incidents.notices.delivery', [$incident, $notice]), [
            'sent_at' => '2026-11-28T12:00', 'channel' => 'email', 'recipients_count' => 120,
            'note' => 'Lo envió el consultorio desde su correo; es el medio que tiene de todos sus pacientes.',
        ])->assertSessionHasNoErrors();

        $this->actingAs($this->admin)->post(route('c26.incidents.status', $incident), ['status' => 'closed', 'note' => 'Atendida.'])->assertSessionHasNoErrors();
        $incident->refresh();
        $this->assertSame(SecurityIncident::STATUS_CLOSED, $incident->status);
        $this->assertNotNull($incident->closed_at);

        // Cerrada no se edita ni genera avisos; se puede reabrir.
        $this->actingAs($this->admin)->patch(route('c26.incidents.update', $incident), $this->payload(['title' => 'Otro']))->assertSessionHasErrors('title');
        $this->actingAs($this->admin)->post(route('c26.incidents.notices.store', $incident), ['audience' => 'patient', 'contact' => 'privacidad@ejemplo.test'])->assertSessionHasErrors('audience');
        $this->actingAs($this->admin)->post(route('c26.incidents.status', $incident), ['status' => 'open', 'note' => 'Se encontró otra copia.'])->assertSessionHasNoErrors();
        $this->assertNull($incident->fresh()->closed_at);

        // Nada de esto envió correos ni notificaciones: el envío lo hace una persona.
        Notification::assertNothingSent();
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
    }

    public function test_el_aviso_a_pacientes_lleva_lo_que_necesitan_para_defenderse(): void
    {
        Notification::fake();
        Mail::fake();
        $incident = $this->createIncident();

        $this->actingAs($this->admin)->post(route('c26.incidents.notices.store', $incident), [
            'audience' => 'patient', 'organization_id' => $this->org->id, 'contact' => 'privacidad@ejemplo.test',
        ])->assertSessionHasNoErrors();
        $notice = SecurityIncidentNotice::firstOrFail();

        $this->assertSame('establishment', $notice->sender_party);
        $this->assertSame('Pacientes afectados de Consultorio Ficticio Norte (aprox. 120)', $notice->recipient_label);
        $body = $notice->body;
        foreach ([
            'Te escribimos de parte de Consultorio Ficticio Norte',
            'Una copia de seguridad con datos de tu expediente',
            'Ocurrió el 27 de noviembre de 2026 y lo detectamos el 28 de noviembre de 2026.',
            '- Datos de identificación (nombre, fecha de nacimiento, CURP)',
            '- Datos de salud de tu expediente',
            'Se retiró la carpeta compartida',
            'Desconfía de llamadas',
            'Escríbenos a privacidad@ejemplo.test e indica el folio '.$incident->folio,
            'Secretaría Anticorrupción y Buen Gobierno',
            'artículo 19 de la Ley Federal de Protección de Datos Personales en Posesión de los Particulares',
        ] as $expected) {
            $this->assertStringContainsString($expected, $body);
        }
        $this->assertStringNotContainsString('—', $body);
        $this->assertDoesNotMatchRegularExpression('/\{[a-z_]+\}/', $body, 'Quedó un marcador sin llenar.');
        $this->assertSame(hash('sha256', $body), $notice->body_sha256);
        $this->assertSame(hash('sha256', file_get_contents(resource_path('views/notices/vulneracion-paciente.txt'))), $notice->template_sha256);

        // Sin establecimiento: datos de la cuenta y el portal, Exclie es responsable y lo envía.
        $this->actingAs($this->admin)->post(route('c26.incidents.notices.store', $incident), [
            'audience' => 'patient', 'organization_id' => null, 'contact' => 'privacidad@ejemplo.test',
        ])->assertSessionHasNoErrors();
        $own = SecurityIncidentNotice::latest('id')->firstOrFail();
        $this->assertSame('exclie', $own->sender_party);
        $this->assertStringContainsString('de parte de Exclie S.A. de C.V.', $own->body);

        $generated = $incident->events()->where('event', 'notice_generated')->get();
        $this->assertCount(2, $generated);
        $this->assertSame([null, $notice->uuid], $generated->first()->changes['notice']);

        Notification::assertNothingSent();
        Mail::assertNothingSent();
    }

    public function test_el_aviso_al_establecimiento_lleva_su_cuenta_y_la_valoracion(): void
    {
        $incident = $this->createIncident();
        $this->actingAs($this->admin)->post(route('c26.incidents.notices.store', $incident), [
            'audience' => 'establishment', 'organization_id' => $this->org2->id, 'contact' => 'privacidad@ejemplo.test',
        ])->assertSessionHasNoErrors();
        $notice = SecurityIncidentNotice::firstOrFail();

        $this->assertSame('exclie', $notice->sender_party);
        $this->assertSame('Responsable de Clínica Ficticia Sur', $notice->recipient_label);
        $this->assertStringContainsString('Aproximadamente 35 pacientes de su establecimiento', $notice->body);
        $this->assertStringContainsString('Todavía la estamos evaluando', $notice->body);
        $this->assertStringContainsString('Salud (expediente) (datos sensibles)', $notice->body);
        $this->assertStringNotContainsString('Consultorio Ficticio Norte', $notice->body);
        $this->assertStringNotContainsString('—', $notice->body);
    }

    public function test_avisos_mal_pedidos_se_rechazan(): void
    {
        $incident = $this->createIncident(['holder_summary' => '', 'holder_recommendations' => '']);
        $otraOrg = Organization::create(['name' => 'Ajena', 'slug' => 'vul-a-'.uniqid(), 'status' => 'active']);

        $this->actingAs($this->admin)->post(route('c26.incidents.notices.store', $incident), [
            'audience' => 'patient', 'organization_id' => $this->org->id, 'contact' => 'privacidad@ejemplo.test',
        ])->assertSessionHasErrors('audience');
        $this->actingAs($this->admin)->post(route('c26.incidents.notices.store', $incident), [
            'audience' => 'establishment', 'organization_id' => $otraOrg->id, 'contact' => 'privacidad@ejemplo.test',
        ])->assertSessionHasErrors('organization_id');
        $this->actingAs($this->admin)->post(route('c26.incidents.notices.store', $incident), [
            'audience' => 'establishment', 'contact' => 'privacidad@ejemplo.test',
        ])->assertSessionHasErrors('organization_id');
        $this->assertSame(0, SecurityIncidentNotice::count());
    }

    public function test_el_envio_se_registra_una_sola_vez_y_el_texto_no_cambia(): void
    {
        $incident = $this->createIncident();
        $this->actingAs($this->admin)->post(route('c26.incidents.notices.store', $incident), [
            'audience' => 'establishment', 'organization_id' => $this->org->id, 'contact' => 'privacidad@ejemplo.test',
        ]);
        $notice = SecurityIncidentNotice::firstOrFail();

        $this->actingAs($this->admin)->post(route('c26.incidents.notices.delivery', [$incident, $notice]), [
            'sent_at' => '2026-11-28T12:00', 'channel' => 'phone', 'note' => 'Llamada a la responsable y correo de confirmación.',
        ])->assertSessionHasNoErrors();
        $notice->refresh();
        $this->assertTrue($notice->isSent());
        $this->assertSame('phone', $notice->sent_channel);
        $this->assertSame('2026-11-28 18:00:00', $notice->sent_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame($this->admin->id, $notice->sent_recorded_by);
        $sent = $incident->events()->where('event', 'notice_sent')->firstOrFail();
        $this->assertSame([null, 'phone'], $sent->changes['sent_channel']);

        $this->actingAs($this->admin)->post(route('c26.incidents.notices.delivery', [$incident, $notice]), [
            'sent_at' => '2026-11-28T12:02', 'channel' => 'email', 'note' => 'Otra vez',
        ])->assertSessionHasErrors('channel');
        $this->assertSame('phone', $notice->fresh()->sent_channel);

        $this->expectException(LogicException::class);
        $notice->update(['body' => 'texto cambiado']);
    }

    public function test_un_aviso_de_otra_vulneracion_no_se_alcanza_por_la_ruta(): void
    {
        $a = $this->createIncident();
        $b = $this->createIncident(['title' => 'Otra vulneración ficticia']);
        $this->actingAs($this->admin)->post(route('c26.incidents.notices.store', $a), [
            'audience' => 'establishment', 'organization_id' => $this->org->id, 'contact' => 'privacidad@ejemplo.test',
        ]);
        $notice = SecurityIncidentNotice::firstOrFail();

        $this->actingAs($this->admin)->post(route('c26.incidents.notices.delivery', [$b, $notice]), [
            'sent_at' => '2026-11-28T12:30', 'channel' => 'email', 'note' => 'Cruce de ids',
        ])->assertNotFound();
        $this->assertFalse($notice->fresh()->isSent());
    }

    /**
     * El despliegue del EMR (~/deploy/desplegar-emr.sh, función clasificar) solo copia como backend estas carpetas;
     * una plantilla en otra (por ejemplo resources/notices/) no llega a producción y generar el aviso fallaría ahí.
     * Si el guion cambia, esta lista se actualiza con él.
     */
    private const RUTAS_QUE_EL_DESPLIEGUE_COPIA = [
        'app/', 'routes/', 'config/', 'bootstrap/', 'database/', 'resources/views/', 'resources/prompts/', 'resources/certs/', 'public/', 'lang/',
    ];

    public function test_las_plantillas_de_aviso_viven_donde_el_despliegue_las_copia(): void
    {
        foreach (SecurityIncidentNoticeComposer::TEMPLATES as $audience => $relative) {
            $path = 'resources/'.$relative;
            $copiada = collect(self::RUTAS_QUE_EL_DESPLIEGUE_COPIA)->contains(fn ($prefijo) => str_starts_with($path, $prefijo));
            $this->assertTrue($copiada, "La plantilla «{$audience}» ({$path}) está fuera de lo que copia el despliegue.");
            $this->assertFileExists(resource_path($relative), $path);
            $this->assertStringNotContainsString('..', $relative, $path);
        }

        // El generador no lee archivos por otro camino que no sea TEMPLATES.
        $source = (string) file_get_contents(app_path('Domain/Privacy/Services/SecurityIncidentNoticeComposer.php'));
        $this->assertSame(0, preg_match_all('/base_path\(|storage_path\(|public_path\(|Storage::/', $source));
        $this->assertSame(1, substr_count($source, 'resource_path('));
        $this->assertSame(1, substr_count($source, 'file_get_contents('));
        $this->assertStringContainsString('resource_path(self::TEMPLATES[$audience])', $source);
    }

    // ── Regla 12: el Residente no lo opera ni lo puede leer ─────────────────────────────────────────────────────────

    public function test_ningun_asistente_de_ia_ni_herramienta_mcp_lee_el_registro(): void
    {
        $dirs = [app_path('Ai'), app_path('Mcp')];
        $hits = [];
        foreach ($dirs as $dir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }
                if (preg_match('/SecurityIncident|security_incident|vulneraci/i', (string) file_get_contents($file->getPathname()))) {
                    $hits[] = str_replace(base_path().'/', '', $file->getPathname());
                }
            }
        }
        $this->assertSame([], $hits, 'El registro de vulneraciones es solo para Super Admin; ninguna herramienta de IA debe leerlo.');
    }
}
