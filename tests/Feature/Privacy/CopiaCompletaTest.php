<?php

namespace Tests\Feature\Privacy;

use App\Domain\Privacy\Services\FullRecordExport\PackagePassword;
use App\Models\FullRecordExport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use ZipArchive;

/**
 * «Mi copia» del médico (28-nov-2026): copia completa, cifrada con AES-256 y legible sin Exclie. Datos ficticios.
 */
class CopiaCompletaTest extends TestCase
{
    use CopiaCompletaEscenario;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararEscenario();
    }

    protected function tearDown(): void
    {
        $this->limpiarEscenario();
        parent::tearDown();
    }

    // ── Contenido ───────────────────────────────────────────────────────────────────────────────────────────────

    public function test_el_paquete_trae_todo_el_inventario_del_paciente(): void
    {
        $this->pedirCopia($this->medicaA)->assertRedirect()->assertSessionHasNoErrors();
        $copia = $this->ultimaCopia($this->medicaA);
        $this->assertSame(FullRecordExport::STATUS_READY, $copia->status, (string) $copia->error);
        $this->assertSame(100, $copia->progress);

        $zip = $this->abrirZip($copia);
        $e = $this->expedienteDe($zip, $this->pacienteA);
        $this->assertNotNull($e, 'El paciente de la médica no está en su copia');

        $this->assertSame('Completo', $e['paciente']['paternal_last_name']);
        $this->assertTrue($e['paciente']['foto']['disponible']);
        foreach (['antecedentes', 'alergias', 'medicamentos', 'vacunas', 'procedimientos', 'mediciones_reportadas', 'antropometria', 'seguros', 'datos_fiscales', 'alertas_de_crisis'] as $seccion) {
            $this->assertCount(1, $e['historia_clinica'][$seccion], "historia_clinica.{$seccion}");
        }

        $consulta = collect($e['consultas'])->firstWhere('id', $this->consultaA->id);
        $this->assertNotNull($consulta);
        $this->assertSame('Ana Prueba', $consulta['medico']['nombre']);
        foreach (['cie10', 'cie11', 'personalizados', 'catalogo'] as $tipo) {
            $this->assertCount(1, $consulta['diagnosticos'][$tipo], "diagnosticos.{$tipo}");
        }
        foreach (['recetas', 'ordenes', 'ordenes_de_estudio', 'vacunas', 'nota_quirurgica', 'padecimiento_actual', 'informes_medicos', 'informes_aseguradora', 'notas_aclaratorias', 'versiones'] as $hijo) {
            $this->assertCount(1, $consulta[$hijo], "consulta.{$hijo}");
        }
        $this->assertCount(2, $consulta['imagenes']);
        $this->assertTrue(collect($consulta['imagenes'])->every(fn ($i) => $i['archivo']['disponible']), 'Imagen moderna y del sistema anterior');
        $this->assertTrue($consulta['informes_aseguradora'][0]['pdf']['disponible']);
        $this->assertSame('Version anterior ficticia', $consulta['versiones'][0]['snapshot']['reason']);
        $this->assertSame('Correccion ficticia', $consulta['versiones'][0]['edit_reason']);
        // La médica es titular con view_all: también ve la interconsulta de B.
        $this->assertNotNull(collect($e['consultas'])->firstWhere('id', $this->consultaDeB->id));

        $this->assertCount(2, $e['resultados']);
        $resultado = collect($e['resultados'])->firstWhere('title', 'Biometria ficticia');
        $this->assertTrue($resultado['archivo']['disponible']);
        $this->assertSame('Laboratorio de Paciente Completo.pdf', $resultado['archivo']['nombre_original']);
        $this->assertTrue($resultado['archivo_resumen_ia']['disponible']);
        $this->assertTrue(collect($e['resultados'])->firstWhere('title', 'Resultado legacy ficticio')['archivo_sistema_anterior']['disponible']);

        foreach (['observaciones_clinicas', 'multimedia', 'artefactos_visuales', 'biosenales', 'dermatomas', 'documentos_emitidos', 'citas', 'pagos', 'cuestionarios', 'dictados', 'archivos_medicos', 'recursos_compartidos', 'derechos_arco', 'procedencia_ia', 'psicologia'] as $seccion) {
            $this->assertCount(1, $e[$seccion], $seccion);
        }
        $this->assertCount(3, $e['archivos_de_consulta'], 'Dos de la consulta de A (uno perdido) y uno de la interconsulta de B');
        $this->assertCount(1, $e['recibos'], 'Solo los recibos que emitió la médica');
        $this->assertSame('REC-FIC-1', $e['recibos'][0]['folio']);
        $this->assertCount(1, $e['recibos'][0]['conceptos']);
        $this->assertTrue($e['multimedia'][0]['archivo']['disponible']);
        $this->assertTrue($e['biosenales'][0]['archivo']['disponible']);
        $this->assertTrue($e['dermatomas'][0]['imagen']['disponible']);
        $this->assertCount(1, $e['dermatomas'][0]['marcas']);
        $this->assertTrue($e['archivos_medicos'][0]['archivo']['disponible']);
        $this->assertTrue($e['recursos_compartidos'][0]['archivo']['disponible']);
        $this->assertCount(1, $e['dictados'][0]['documentos_generados']);
        $this->assertFalse($e['dictados'][0]['audio']['disponible']);

        $this->assertCount(1, $e['imagenologia']['cargas']);
        $this->assertTrue($e['imagenologia']['cargas'][0]['archivo']['disponible']);
        $this->assertSame('1.2.826.0.1.999', $e['imagenologia']['cargas'][0]['studies_json'][0]['study_instance_uid']);
        $this->assertCount(1, $e['imagenologia']['informes']);
        $this->assertCount(1, $e['imagenologia']['informes'][0]['enmiendas']);
        $this->assertCount(1, $e['imagenologia']['informes_ia']);

        $documento = $e['documentos_emitidos'][0];
        $this->assertSame('R-000001', $documento['folio_display']);
        $this->assertSame('canonico ficticio', $documento['canonical_string']);
        $this->assertArrayHasKey('pdf', $documento);

        foreach (['privacidad', 'eventos', 'inteligencia_artificial', 'avisos_aceptados'] as $seccion) {
            $this->assertCount(1, $e['consentimientos'][$seccion], "consentimientos.{$seccion}");
        }
        $this->assertCount(1, $e['nutricion']['planes']);
        $this->assertCount(1, $e['nutricion']['asignaciones']);
        $this->assertTrue($e['nutricion']['planes'][0]['pdf']['disponible']);

        $this->assertNotEmpty($e['bitacora']['lecturas']);
        $this->assertSame('view_expediente', $e['bitacora']['lecturas'][0]['action']);
        $this->assertCount(1, $e['bitacora']['cambios_de_acceso']);
        $this->assertNotEmpty($e['bitacora']['acceso_actual']);
        $this->assertCount(1, $e['bitacora']['solicitudes_de_acceso']);
        $this->assertCount(2, $e['bitacora']['escrituras']);

        // Cada archivo listado como disponible viene en el ZIP y su huella coincide.
        $disponibles = collect($e['archivos'])->where('disponible', true);
        // 16 archivos distintos en disco (el adjunto repetido de la interconsulta va una sola vez). El PDF del documento
        // firmado de este escenario no se puede pintar (su snapshot es mínimo): queda listado como no disponible con su
        // motivo, y el contenido firmado completo va en snapshot y canonical_string.
        $this->assertGreaterThanOrEqual(16, $disponibles->count());
        // La carpeta completa del sistema anterior no entra (la pantalla no la lista): la foto antigua tampoco.
        $this->assertArrayNotHasKey('archivos_del_sistema_anterior', $e);
        $this->assertNull(collect($e['archivos'])->firstWhere('nombre_original', 'perfil.jpeg'));
        $this->assertSame('documentos-emitidos', $documento['pdf']['categoria']);
        foreach ($disponibles as $archivo) {
            $contenido = $zip->getFromName($archivo['ruta']);
            $this->assertNotFalse($contenido, "Falta {$archivo['ruta']} en el ZIP");
            $this->assertSame($archivo['sha256'], hash('sha256', $contenido), "Huella de {$archivo['ruta']}");
        }
        $perdido = collect($e['archivos'])->firstWhere('nombre_original', 'perdido.pdf');
        $this->assertFalse($perdido['disponible']);
        $this->assertNotEmpty($perdido['motivo']);
        $this->assertGreaterThanOrEqual(1, $copia->files_missing);

        // Formato abierto: visor, LEEME, manifiesto, ficha y el .js gemelo del expediente.
        foreach (['index.html', 'visor/visor.js', 'visor/visor.css', 'visor/indice.js', 'LEEME.txt', 'COMO-ABRIR.txt', 'MANIFIESTO.json', 'datos/exportacion.json', 'datos/indice.json'] as $nombre) {
            $this->assertNotFalse($zip->locateName($nombre), "Falta {$nombre}");
        }
        $carpeta = collect($this->indice($zip)['pacientes'])->firstWhere('nombre', 'Paciente Completo Ficticio')['carpeta'];
        $js = (string) $zip->getFromName("pacientes/{$carpeta}/expediente.js");
        $this->assertStringStartsWith('ExclieCopia.cargar("'.$carpeta.'", ', $js);
        $this->assertStringContainsString('Paciente', (string) $zip->getFromName('LEEME.txt'));
        $manifiesto = json_decode((string) $zip->getFromName('MANIFIESTO.json'), true);
        $json = collect($manifiesto['archivos'])->firstWhere('ruta', "pacientes/{$carpeta}/expediente.json");
        $this->assertSame(hash('sha256', (string) $zip->getFromName("pacientes/{$carpeta}/expediente.json")), $json['sha256']);
    }

    public function test_los_nombres_dentro_del_zip_no_traen_datos_del_paciente(): void
    {
        $this->pedirCopia($this->medicaA);
        $zip = $this->abrirZip($this->ultimaCopia($this->medicaA), null);
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $nombre = (string) $zip->getNameIndex($i);
            $this->assertStringNotContainsStringIgnoringCase('completo', $nombre, 'Un nombre de entrada (no cifrado) trae el apellido');
            $this->assertStringNotContainsStringIgnoringCase('laboratorio', $nombre, 'Un nombre de entrada trae el nombre original del archivo');
        }
    }

    public function test_no_salen_secretos_ni_credenciales(): void
    {
        $this->pedirCopia($this->medicaA);
        $zip = $this->abrirZip($this->ultimaCopia($this->medicaA));
        $todo = '';
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $nombre = (string) $zip->getNameIndex($i);
            if (str_ends_with($nombre, '.json')) {
                $todo .= $zip->getFromIndex($i);
            }
        }
        $this->assertStringNotContainsString('secreto-pacs', $todo, 'Credenciales del PACS en la copia');
        $this->assertStringNotContainsString('pacs_url', $todo);
        $this->assertStringNotContainsString('tokenverificacionficticio', $todo);
        foreach (['10.9.9.9', '10.0.0.1', '10.0.0.2', '10.0.0.3', '10.0.0.4', '10.0.0.5', '10.0.0.6', '10.8.8.8'] as $ip) {
            $this->assertStringNotContainsString($ip, $todo, "Salió una dirección IP ({$ip}): versiones, notas, consentimientos o bitácora");
        }
        $this->assertStringNotContainsString('Navegador ficticio', $todo);
        $this->assertStringNotContainsString('"password"', $todo);
    }

    public function test_un_adjunto_activo_no_puede_ejecutarse_en_el_visor(): void
    {
        // H3: un .html (o .svg) conservaba su extensión y, abierto desde el visor, ejecutaba código con acceso a la copia.
        \Illuminate\Support\Facades\Storage::disk('public')->put('consultations/pagina-ficticia.html', '<script>document.title="EJECUTADO"</script>');
        \Illuminate\Support\Facades\Storage::disk('gcs')->put('clinical_media/'.$this->pacienteA->id.'/dibujo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        DB::table('consultation_files')->insert(['consultation_id' => $this->consultaA->id, 'patient_id' => $this->pacienteA->id, 'file_path' => 'consultations/pagina-ficticia.html',
            'file_name' => 'pagina.html', 'file_type' => 'text/html', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('clinical_media')->insert(['patient_id' => $this->pacienteA->id, 'consultation_id' => $this->consultaA->id, 'disk' => 'gcs',
            'path' => 'clinical_media/'.$this->pacienteA->id.'/dibujo.svg', 'mime_type' => 'image/png', 'size_bytes' => 80, 'created_by_user_id' => $this->medicaA->id,
            'media_type' => 'other', 'created_at' => now(), 'updated_at' => now()]);

        $this->pedirCopia($this->medicaA);
        $zip = $this->abrirZip($this->ultimaCopia($this->medicaA));
        $e = $this->expedienteDe($zip, $this->pacienteA);

        $html = collect($e['archivos'])->firstWhere('nombre_original', 'pagina.html');
        $svg = collect($e['archivos'])->firstWhere('nombre_original', 'dibujo.svg');
        $this->assertStringEndsWith('.bin', $html['ruta']);
        $this->assertStringEndsWith('.bin', $svg['ruta'], 'La extensión manda aunque el tipo diga imagen');
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $nombre = (string) $zip->getNameIndex($i);
            if (str_contains($nombre, '/archivos/')) {
                $this->assertDoesNotMatchRegularExpression('/\.(html?|xhtml|svg|js|mjs|xml|xsl)$/i', $nombre, "Adjunto activo con su extensión: {$nombre}");
            }
        }
        $indice = (string) $zip->getFromName('index.html');
        $this->assertStringContainsString('Content-Security-Policy', $indice);
        $this->assertStringContainsString("script-src 'self'", $indice);
        $this->assertStringNotContainsString('unsafe-inline', $indice);
        $this->assertStringContainsString("download: verEnNavegador ? null : ''", (string) $zip->getFromName('visor/visor.js'));
    }

    // ── Cifrado ─────────────────────────────────────────────────────────────────────────────────────────────────

    public function test_se_descifra_con_la_contrasena_y_no_sin_ella(): void
    {
        $this->pedirCopia($this->medicaA);
        $copia = $this->ultimaCopia($this->medicaA);

        $sinClave = $this->abrirZip($copia, null);
        $this->assertFalse($sinClave->getFromName('LEEME.txt'), 'Se leyó sin contraseña');
        $mala = $this->abrirZip($copia, 'Otra-clave-0000');
        $this->assertFalse($mala->getFromName('LEEME.txt'), 'Se leyó con una contraseña equivocada');
        $buena = $this->abrirZip($copia);
        $this->assertStringContainsString('COPIA COMPLETA', (string) $buena->getFromName('LEEME.txt'));

        for ($i = 0; $i < $buena->numFiles; $i++) {
            $stat = $buena->statIndex($i);
            $esperado = $stat['name'] === 'COMO-ABRIR.txt' ? ZipArchive::EM_NONE : ZipArchive::EM_AES_256;
            $this->assertSame($esperado, $stat['encryption_method'], "Cifrado de {$stat['name']}");
        }
        // El único archivo sin cifrar no trae datos de nadie.
        $comoAbrir = (string) $sinClave->getFromName('COMO-ABRIR.txt');
        $this->assertStringContainsString('7-Zip', $comoAbrir);
        $this->assertStringNotContainsString('Completo', $comoAbrir);
        // Los bytes del paquete no traen el texto de los datos en claro.
        $crudo = (string) file_get_contents((string) $copia->packagePath());
        $this->assertStringNotContainsString('Antecedente ficticio', $crudo);
        $this->assertStringNotContainsString('Receta ficticia', $crudo);
    }

    public function test_la_contrasena_no_queda_en_el_servidor(): void
    {
        $this->pedirCopia($this->medicaA);
        $copia = $this->ultimaCopia($this->medicaA);

        $this->assertNull(PackagePassword::get($copia), 'La contraseña sigue en caché después de cifrar');
        foreach (['full_record_exports', 'audit_logs', 'jobs', 'failed_jobs', 'patient_record_views'] as $tabla) {
            $filas = json_encode(DB::table($tabla)->get());
            $this->assertStringNotContainsString(self::CLAVE, (string) $filas, "La contraseña quedó en {$tabla}");
        }
        $log = storage_path('logs/laravel.log');
        if (is_file($log)) {
            $this->assertStringNotContainsString(self::CLAVE, (string) file_get_contents($log));
        }
    }

    public function test_la_contrasena_debe_ser_fuerte_y_distinta_a_la_de_la_cuenta(): void
    {
        $this->actingAs($this->medicaA)->post(route('v2.copia-completa.store'), ['password' => 'corta1', 'password_confirmation' => 'corta1', 'consent' => true])
            ->assertSessionHasErrors('password');
        // 12 caracteres ya no alcanzan: un paquete cifrado se ataca fuera de línea.
        $this->actingAs($this->medicaA)->post(route('v2.copia-completa.store'), ['password' => 'Clave12345ab', 'password_confirmation' => 'Clave12345ab', 'consent' => true])
            ->assertSessionHasErrors('password');
        $this->actingAs($this->medicaA)->post(route('v2.copia-completa.store'), ['password' => self::CLAVE, 'password_confirmation' => 'Otra-clave-0000', 'consent' => true])
            ->assertSessionHasErrors('password');
        $this->actingAs($this->medicaA)->post(route('v2.copia-completa.store'), ['password' => self::CLAVE, 'password_confirmation' => self::CLAVE])
            ->assertSessionHasErrors('consent');

        $this->medicaA->forceFill(['password' => bcrypt('Cuenta-ficticia-2026')])->save();
        $this->actingAs($this->medicaA)->post(route('v2.copia-completa.store'), ['password' => 'Cuenta-ficticia-2026', 'password_confirmation' => 'Cuenta-ficticia-2026', 'consent' => true])
            ->assertSessionHasErrors('password');

        $this->assertSame(0, FullRecordExport::query()->count());
        // Laravel no regresa la contraseña a la sesión al fallar.
        $this->assertNull(session()->getOldInput('password'));
    }

    // ── Visibilidad ─────────────────────────────────────────────────────────────────────────────────────────────

    public function test_la_copia_del_medico_no_trae_pacientes_de_otro_medico_ni_de_otro_establecimiento(): void
    {
        // A también tiene acceso de invitada (vigente) a un paciente de B: es de B, no entra.
        $this->pacienteB->doctors()->attach($this->medicaA->id, ['role' => 'guest', 'access_granted_at' => now(), 'permissions' => json_encode(['view_all_consultations' => true])]);

        $this->pedirCopia($this->medicaA);
        $zip = $this->abrirZip($this->ultimaCopia($this->medicaA));

        $this->assertNotNull($this->expedienteDe($zip, $this->pacienteA));
        $this->assertNull($this->expedienteDe($zip, $this->pacienteB), 'Se llevó un paciente de otro médico');
        $this->assertNull($this->expedienteDe($zip, $this->pacienteZ), 'Se llevó un paciente de otro establecimiento');
        $this->assertSame(1, $this->indice($zip)['totales']['pacientes']);
    }

    public function test_sin_ver_todas_las_consultas_solo_lleva_las_suyas(): void
    {
        // La fila de A deja de ver todas y A no creó al paciente: en pantalla solo ve las consultas que ella hizo.
        $this->pacienteA->forceFill(['created_by_user_id' => $this->asistenteA->id])->save();
        $this->pacienteA->doctors()->updateExistingPivot($this->medicaA->id, ['permissions' => json_encode(['view_all_consultations' => false])]);

        $this->pedirCopia($this->medicaA);
        $e = $this->expedienteDe($this->abrirZip($this->ultimaCopia($this->medicaA)), $this->pacienteA);

        $ids = collect($e['consultas'])->pluck('id')->all();
        $this->assertContains($this->consultaA->id, $ids);
        $this->assertNotContains($this->consultaDeB->id, $ids, 'Trae una consulta de otro médico que no ve en pantalla');
        $this->assertCount(2, $e['archivos_de_consulta'], 'El adjunto de la consulta de B no entra');
    }

    public function test_un_legacy_id_repetido_no_trae_archivos_de_otra_persona(): void
    {
        // H1: legacy_id no es único. El paciente de otro establecimiento comparte el número con el de la médica A.
        $this->pacienteZ->forceFill(['legacy_id' => 777001])->save();
        \Illuminate\Support\Facades\DB::table('clinical_results')->insert(['organization_id' => $this->orgZ->id, 'patient_id' => $this->pacienteZ->id,
            'title' => 'Resultado legacy de Z', 'legacy_filename' => 'otro-nombre.pdf', 'created_at' => now(), 'updated_at' => now()]);

        $this->pedirCopia($this->medicoZ);
        $zip = $this->abrirZip($this->ultimaCopia($this->medicoZ));
        $e = $this->expedienteDe($zip, $this->pacienteZ);

        $this->assertNotNull($e);
        $nombres = collect($e['archivos'])->pluck('nombre_original')->filter()->all();
        $this->assertNotContains('lab-legacy.pdf', $nombres, 'Salió un archivo de otra paciente por compartir legacy_id');
        $this->assertNotContains('perfil.jpeg', $nombres);
        $this->assertSame([], collect($e['archivos'])->where('disponible', true)->all());
        $this->assertFalse(collect($e['resultados'])->firstWhere('title', 'Resultado legacy de Z')['archivo_sistema_anterior']['disponible']);
    }

    public function test_un_resultado_legacy_de_otro_establecimiento_no_trae_su_archivo(): void
    {
        // Igual que LegacyAssetController::clinicalResultFile: el resultado debe ser del establecimiento del usuario.
        \Illuminate\Support\Facades\DB::table('clinical_results')->where('legacy_filename', 'lab-legacy.pdf')->update(['organization_id' => $this->orgZ->id]);

        $this->pedirCopia($this->medicaA);
        $e = $this->expedienteDe($this->abrirZip($this->ultimaCopia($this->medicaA)), $this->pacienteA);

        $this->assertArrayNotHasKey('archivo_sistema_anterior', collect($e['resultados'])->firstWhere('title', 'Resultado legacy ficticio'));
        $this->assertNull(collect($e['archivos'])->firstWhere('nombre_original', 'Resultado legacy ficticio'));
    }

    public function test_titular_solo_por_apertura_de_su_equipo_no_entra_y_por_alta_del_equipo_si(): void
    {
        // H7: la asistente de A abre el expediente del paciente de B; PatientController vuelve titular a A.
        DB::table('doctor_team_members')->insert(['organization_id' => $this->orgA->id, 'principal_user_id' => $this->medicaA->id,
            'member_user_id' => $this->asistenteA->id, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $this->pacienteB->doctors()->attach($this->medicaA->id, ['role' => 'owner', 'access_granted_at' => now(),
            'granted_by_user_id' => $this->asistenteA->id, 'permissions' => json_encode(['view_all_consultations' => true])]);
        // Y da de alta a otro paciente para A: ese sí es de A, aunque A todavía no lo atienda.
        $altaDelEquipo = \App\Models\Patient::factory()->create(['organization_id' => $this->orgA->id, 'created_by_user_id' => $this->asistenteA->id, 'curp' => null, 'email' => null]);
        $altaDelEquipo->doctors()->attach($this->medicaA->id, ['role' => 'owner', 'access_granted_at' => now()]);

        $this->pedirCopia($this->medicaA);
        $zip = $this->abrirZip($this->ultimaCopia($this->medicaA));

        $this->assertNull($this->expedienteDe($zip, $this->pacienteB), 'Se llevó a un paciente de otro médico por una apertura de su equipo');
        $this->assertNotNull($this->expedienteDe($zip, $altaDelEquipo));
        $this->assertNotNull($this->expedienteDe($zip, $this->pacienteA));
    }

    public function test_el_titular_sin_permisos_registrados_lleva_todas_las_consultas(): void
    {
        // Paciente importado: lo creó otra cuenta y la fila de titular no trae permisos. Al abrir el expediente,
        // PatientController le pone view_all a todo titular; la copia no debe quedarse con menos.
        $this->pacienteA->forceFill(['created_by_user_id' => $this->asistenteA->id])->save();
        \Illuminate\Support\Facades\DB::table('doctor_patient')->where('patient_id', $this->pacienteA->id)
            ->where('user_id', $this->medicaA->id)->update(['permissions' => null]);

        $this->pedirCopia($this->medicaA);
        $ids = collect($this->expedienteDe($this->abrirZip($this->ultimaCopia($this->medicaA)), $this->pacienteA)['consultas'])->pluck('id')->all();

        $this->assertContains($this->consultaDeB->id, $ids);
        $this->assertContains($this->consultaA->id, $ids);
    }

    public function test_el_titular_con_acceso_vencido_no_lleva_al_paciente(): void
    {
        $this->pacienteA->forceFill(['created_by_user_id' => $this->asistenteA->id])->save();
        $this->pacienteA->doctors()->updateExistingPivot($this->medicaA->id, ['access_expires_at' => now()->subDay()]);

        $this->pedirCopia($this->medicaA);
        $this->assertNull($this->expedienteDe($this->abrirZip($this->ultimaCopia($this->medicaA)), $this->pacienteA));
    }

    public function test_el_paciente_borrado_y_la_consulta_borrada_no_entran(): void
    {
        $this->consultaDeB->delete();
        $this->pacienteB->doctors()->attach($this->medicaA->id, ['role' => 'owner', 'access_granted_at' => now()]);
        $this->pacienteB->delete();

        $this->pedirCopia($this->medicaA);
        $zip = $this->abrirZip($this->ultimaCopia($this->medicaA));
        $this->assertNull($this->expedienteDe($zip, $this->pacienteB));
        $this->assertNotContains($this->consultaDeB->id, collect($this->expedienteDe($zip, $this->pacienteA)['consultas'])->pluck('id')->all());
    }

    public function test_el_administrador_lleva_su_establecimiento_y_nada_mas(): void
    {
        $this->pedirCopia($this->adminA)->assertSessionHasNoErrors();
        $copia = $this->ultimaCopia($this->adminA);
        $this->assertSame('establecimiento', $copia->scope);
        $zip = $this->abrirZip($copia);

        $this->assertNotNull($this->expedienteDe($zip, $this->pacienteA));
        $this->assertNotNull($this->expedienteDe($zip, $this->pacienteB));
        $this->assertNull($this->expedienteDe($zip, $this->pacienteZ));
        $this->assertCount(2, $this->expedienteDe($zip, $this->pacienteA)['recibos'], 'El establecimiento ve los recibos de todos sus médicos');
    }

    public function test_un_super_admin_solo_lleva_sus_propios_pacientes(): void
    {
        $soporte = $this->usuarioCopia('cc-soporte', 'Super Admin', $this->orgA);
        $this->pedirCopia($soporte)->assertSessionHasNoErrors();
        $this->assertSame(0, $this->indice($this->abrirZip($this->ultimaCopia($soporte)))['totales']['pacientes']);
    }

    public function test_quien_no_es_dueno_de_los_datos_no_puede_pedirla(): void
    {
        $enfermera = $this->usuarioCopia('cc-enfermera', 'Enfermería', $this->orgA);
        $paciente = $this->usuarioCopia('cc-paciente', 'Paciente', $this->orgA);
        foreach ([$this->asistenteA, $enfermera, $paciente] as $u) {
            $this->actingAs($u)->get(route('v2.copia-completa.index'))->assertForbidden();
            $this->pedirCopia($u)->assertForbidden();
        }
        // Un médico que ya no es miembro de su establecimiento actual no exporta.
        $exMiembro = $this->usuarioCopia('cc-medico-ex', 'Médico', $this->orgA);
        DB::table('organization_user')->where('user_id', $exMiembro->id)->delete();
        $this->pedirCopia($exMiembro)->assertForbidden();
        // Un administrador que no es miembro de su establecimiento actual tampoco.
        $intruso = $this->usuarioCopia('cc-admin-intruso', 'Administrador', $this->orgZ);
        $intruso->forceFill(['current_organization_id' => $this->orgA->id])->save();
        $this->pedirCopia($intruso)->assertForbidden();

        $this->assertSame(0, FullRecordExport::query()->count());
    }

    public function test_solo_quien_la_pidio_la_descarga_o_la_borra(): void
    {
        $this->pedirCopia($this->medicaA);
        $copia = $this->ultimaCopia($this->medicaA);

        foreach ([$this->medicoB, $this->adminA, $this->medicoZ] as $otro) {
            $this->actingAs($otro)->get(route('v2.copia-completa.download', $copia->uuid))->assertNotFound();
            $this->actingAs($otro)->delete(route('v2.copia-completa.destroy', $copia->uuid))->assertNotFound();
        }
        $this->assertSame(0, $copia->fresh()->downloads_count);

        $respuesta = $this->actingAs($this->medicaA)->get(route('v2.copia-completa.download', $copia->uuid));
        $respuesta->assertOk();
        $this->assertStringContainsString('no-store', (string) $respuesta->headers->get('Cache-Control'));
        $this->assertSame(1, $copia->fresh()->downloads_count);
    }

    public function test_quien_perdio_el_acceso_ya_no_descarga_su_copia(): void
    {
        $this->pedirCopia($this->medicaA)->assertSessionHasNoErrors();
        $copia = $this->ultimaCopia($this->medicaA);
        $this->actingAs($this->medicaA)->get(route('v2.copia-completa.download', $copia->uuid))->assertOk();

        // Deja de ser miembro de su establecimiento: la copia que pidió ya no baja.
        DB::table('organization_user')->where('user_id', $this->medicaA->id)->where('organization_id', $this->orgA->id)->delete();
        $this->actingAs($this->medicaA->fresh())->get(route('v2.copia-completa.download', $copia->uuid))->assertForbidden();

        // De vuelta como miembro, pero parada en otro establecimiento: tampoco.
        DB::table('organization_user')->insert(['user_id' => $this->medicaA->id, 'organization_id' => $this->orgA->id, 'role' => 'member', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('organization_user')->insert(['user_id' => $this->medicaA->id, 'organization_id' => $this->orgZ->id, 'role' => 'member', 'created_at' => now(), 'updated_at' => now()]);
        $this->medicaA->forceFill(['current_organization_id' => $this->orgZ->id])->save();
        $this->actingAs($this->medicaA->fresh())->get(route('v2.copia-completa.download', $copia->uuid))->assertForbidden();
        $this->assertSame(1, $copia->fresh()->downloads_count);
    }

    public function test_borrar_en_duro_al_usuario_no_choca_con_sus_copias(): void
    {
        // H5: la limpieza nocturna de demostraciones borra usuarios en duro; la bitácora de copias no lo impide.
        $solo = $this->usuarioCopia('cc-medico-sin-datos', 'Médico', $this->orgA);
        $this->pedirCopia($solo)->assertSessionHasNoErrors();
        $copia = $this->ultimaCopia($solo);

        DB::table('model_has_roles')->where('model_id', $solo->id)->delete();
        DB::table('users')->where('id', $solo->id)->delete();

        $this->assertDatabaseHas('full_record_exports', ['id' => $copia->id]);
        $this->artisan('exclie:copia-completa:purgar')->assertSuccessful();
    }

    public function test_la_cuenta_de_demostracion_no_arma_copias(): void
    {
        config(['demo.enabled' => true, 'demo.user_email' => $this->medicaA->email]);

        $this->pedirCopia($this->medicaA)->assertSessionHas('error');
        $this->actingAs($this->medicaA)->postJson(route('v2.copia-completa.store'), [
            'password' => self::CLAVE, 'password_confirmation' => self::CLAVE, 'consent' => true,
        ])->assertForbidden();
        $this->assertSame(0, FullRecordExport::query()->count());
    }

    // ── Operación y bitácora ────────────────────────────────────────────────────────────────────────────────────

    public function test_bitacora_de_solicitud_descarga_y_paciente_incluido(): void
    {
        $this->pedirCopia($this->medicaA);
        $copia = $this->ultimaCopia($this->medicaA);
        $this->actingAs($this->medicaA)->get(route('v2.copia-completa.download', $copia->uuid))->assertOk();

        $acciones = DB::table('audit_logs')->where('entity_type', 'FullRecordExport')->where('entity_id', $copia->id)->pluck('action')->all();
        $this->assertContains('copia_completa.solicitada', $acciones);
        $this->assertContains('copia_completa.lista', $acciones);
        $this->assertContains('copia_completa.descargada', $acciones);
        $solicitud = DB::table('audit_logs')->where('action', 'copia_completa.solicitada')->first();
        $this->assertSame($this->medicaA->id, (int) $solicitud->actor_user_id);

        $this->assertTrue(DB::table('patient_record_views')->where('patient_id', $this->pacienteA->id)
            ->where('user_id', $this->medicaA->id)->where('action', 'copia_completa')->exists());
        $this->assertFalse(DB::table('patient_record_views')->where('patient_id', $this->pacienteB->id)->where('action', 'copia_completa')->exists());
    }

    public function test_caduca_se_borra_del_servidor_y_queda_en_la_bitacora(): void
    {
        $this->pedirCopia($this->medicaA);
        $copia = $this->ultimaCopia($this->medicaA);
        $ruta = (string) $copia->packagePath();
        $this->assertFileExists($ruta);
        $this->assertTrue($copia->expires_at->between(now()->addHours(23), now()->addHours(25)));

        $this->travel(25)->hours();
        $this->actingAs($this->medicaA)->get(route('v2.copia-completa.download', $copia->uuid))->assertStatus(410);
        $this->artisan('exclie:copia-completa:purgar')->assertSuccessful();

        $copia->refresh();
        $this->assertSame(FullRecordExport::STATUS_EXPIRED, $copia->status);
        $this->assertNotNull($copia->purged_at);
        $this->assertFileDoesNotExist($ruta);
        $this->assertDirectoryDoesNotExist($copia->workDir());
        $this->assertTrue(DB::table('audit_logs')->where('action', 'copia_completa.caducada')->where('entity_id', $copia->id)->exists());
    }

    public function test_borrar_ahora_quita_el_paquete_y_deja_la_fila(): void
    {
        $this->pedirCopia($this->medicaA);
        $copia = $this->ultimaCopia($this->medicaA);

        $this->actingAs($this->medicaA)->delete(route('v2.copia-completa.destroy', $copia->uuid))->assertRedirect();

        $copia->refresh();
        $this->assertSame(FullRecordExport::STATUS_DELETED, $copia->status);
        $this->assertDirectoryDoesNotExist($copia->workDir());
        $this->actingAs($this->medicaA)->get(route('v2.copia-completa.download', $copia->uuid))->assertStatus(410);
        $this->assertTrue(DB::table('audit_logs')->where('action', 'copia_completa.borrada')->exists());
    }

    public function test_purgar_limpia_copias_atoradas_y_carpetas_huerfanas(): void
    {
        $atorada = FullRecordExport::create([
            'user_id' => $this->medicaA->id, 'organization_id' => $this->orgA->id, 'scope' => 'medico', 'status' => FullRecordExport::STATUS_BUILDING,
            'format_version' => '1.0', 'consent_version' => 'x', 'consented_at' => now(),
        ]);
        PackagePassword::put($atorada, self::CLAVE);
        mkdir($atorada->workDir().'/staging', 0700, true);
        $huerfana = $this->dirCopias.'/'.\Illuminate\Support\Str::uuid();
        mkdir($huerfana, 0700, true);
        mkdir($this->dirCopias.'/no-es-uuid', 0700, true);

        $this->travel(7)->hours();
        $this->artisan('exclie:copia-completa:purgar')->assertSuccessful();

        $this->assertSame(FullRecordExport::STATUS_FAILED, $atorada->fresh()->status);
        $this->assertNull(PackagePassword::get($atorada));
        $this->assertDirectoryDoesNotExist($atorada->workDir());
        $this->assertDirectoryDoesNotExist($huerfana);
        $this->assertDirectoryExists($this->dirCopias.'/no-es-uuid', 'Solo se borran carpetas con nombre de copia');
    }

    public function test_tope_por_copia_y_reserva_de_disco(): void
    {
        config(['copia-completa.max_package_gb' => 0.000001]);
        $this->pedirCopia($this->medicaA)->assertSessionHasNoErrors();
        $copia = $this->ultimaCopia($this->medicaA);
        $this->assertSame(FullRecordExport::STATUS_FAILED, $copia->status);
        $this->assertStringContainsString('tope por copia', (string) $copia->error);
        $this->assertDirectoryDoesNotExist($copia->workDir());

        config(['copia-completa.max_package_gb' => 10, 'copia-completa.min_free_gb' => 1_000_000]);
        $this->pedirCopia($this->medicaA)->assertSessionHasErrors('export');
    }

    public function test_una_a_la_vez_y_con_enfriamiento(): void
    {
        config(['copia-completa.cooldown_minutes' => 30]);
        $this->pedirCopia($this->medicaA)->assertSessionHasNoErrors();
        $this->pedirCopia($this->medicaA)->assertSessionHasErrors('export');

        FullRecordExport::query()->update(['status' => FullRecordExport::STATUS_BUILDING]);
        config(['copia-completa.cooldown_minutes' => 0]);
        $this->pedirCopia($this->medicaA)->assertSessionHasErrors('export');
    }

    public function test_la_pantalla_muestra_alcance_avance_y_descarga_propia(): void
    {
        $this->pedirCopia($this->medicaA);
        $this->pedirCopia($this->adminA);

        $this->actingAs($this->medicaA)->get(route('v2.copia-completa.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('V2/Privacy/MiCopia')
                ->where('alcance.tipo', 'medico')
                ->has('copias', 1)
                ->where('copias.0.estado', 'ready')
                ->where('copias.0.avance', 100)
                ->where('copias.0.descargable', true)
                ->missing('copias.0.path'));
        $this->assertFalse(Cache::has('copia-completa:clave:'.$this->ultimaCopia($this->medicaA)->uuid));
    }
}
