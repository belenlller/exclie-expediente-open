<?php

namespace Tests\Feature\Privacy;

use App\Http\Middleware\EnsureLegalDocumentsAccepted;
use App\Models\Consultation;
use App\Models\FullRecordExport;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use ZipArchive;

/**
 * Escenario de «Mi copia» con datos 100 % ficticios.
 *
 * Establecimiento A: la médica A, titular de un paciente «completo» (un registro en cada tabla del inventario y un
 * archivo en cada disco); el médico B con su propio paciente y una consulta en el de A; un administrador y una
 * asistente. Establecimiento Z: un médico con su paciente.
 */
trait CopiaCompletaEscenario
{
    protected const CLAVE = 'Clave-ficticia-2026';

    protected Organization $orgA;

    protected Organization $orgZ;

    protected User $medicaA;

    protected User $medicoB;

    protected User $adminA;

    protected User $asistenteA;

    protected User $medicoZ;

    protected int $doctorA;

    protected int $doctorB;

    protected Patient $pacienteA;

    protected Patient $pacienteB;

    protected Patient $pacienteZ;

    protected Consultation $consultaA;

    protected Consultation $consultaDeB;

    protected string $dirCopias;

    protected string $pdfAseguradora;

    protected function prepararEscenario(): void
    {
        config(['scout.driver' => 'null']);
        $this->withoutMiddleware(EnsureLegalDocumentsAccepted::class);
        foreach (['public', 'gcs', 'legacy_v1', 'local'] as $disco) {
            Storage::fake($disco);
        }
        $this->dirCopias = storage_path('framework/testing/copias-completas-'.Str::random(8));
        config([
            'copia-completa.dir' => $this->dirCopias,
            'copia-completa.enabled' => true,
            'copia-completa.min_free_gb' => 0,
            'copia-completa.cooldown_minutes' => 0,
            'copia-completa.batch_patients' => 2,
        ]);

        foreach (['Médico', 'Asistente', 'Administrador', 'Paciente', 'Enfermería', 'Super Admin'] as $rol) {
            Role::findOrCreate($rol, 'web');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->orgA = Organization::create(['name' => 'Consultorio ficticio A', 'slug' => 'cc-a-'.uniqid(), 'status' => 'active', 'timezone' => 'America/Chihuahua']);
        $this->orgZ = Organization::create(['name' => 'Consultorio ficticio Z', 'slug' => 'cc-z-'.uniqid(), 'status' => 'active']);

        $this->medicaA = $this->usuarioCopia('cc-medica-a', 'Médico', $this->orgA);
        $this->medicoB = $this->usuarioCopia('cc-medico-b', 'Médico', $this->orgA);
        // Membresía de administración, como la dejaron las importaciones del sistema anterior (ExportScope).
        $this->adminA = $this->usuarioCopia('cc-admin-a', 'Administrador', $this->orgA, 'Administrador');
        $this->asistenteA = $this->usuarioCopia('cc-asistente-a', 'Asistente', $this->orgA);
        $this->medicoZ = $this->usuarioCopia('cc-medico-z', 'Médico', $this->orgZ);

        $this->doctorA = $this->fichaMedico($this->medicaA, $this->orgA, 'Ana', 'Prueba');
        $this->doctorB = $this->fichaMedico($this->medicoB, $this->orgA, 'Beto', 'Ensayo');

        $this->pacienteA = $this->pacienteCopia($this->orgA, $this->medicaA, ['first_name' => 'Paciente', 'paternal_last_name' => 'Completo', 'maternal_last_name' => 'Ficticio', 'legacy_id' => 777001, 'profile_photo_path' => 'patient-photos/perfil-ficticio.jpg']);
        $this->pacienteB = $this->pacienteCopia($this->orgA, $this->medicoB, ['first_name' => 'Paciente', 'paternal_last_name' => 'DeOtro', 'maternal_last_name' => 'Medico']);
        $this->pacienteZ = $this->pacienteCopia($this->orgZ, $this->medicoZ, ['first_name' => 'Paciente', 'paternal_last_name' => 'Otro', 'maternal_last_name' => 'Establecimiento']);

        $this->consultaA = $this->consulta($this->pacienteA, $this->medicaA, $this->doctorA, 'Control ficticio de la médica A');
        $this->consultaDeB = $this->consulta($this->pacienteA, $this->medicoB, $this->doctorB, 'Interconsulta ficticia de B');
        $this->consulta($this->pacienteB, $this->medicoB, $this->doctorB, 'Consulta ficticia del paciente de B');
        $this->consulta($this->pacienteZ, $this->medicoZ, null, 'Consulta ficticia de otro establecimiento');

        $this->llenarPacienteCompleto();
    }

    protected function limpiarEscenario(): void
    {
        File::deleteDirectory($this->dirCopias);
        // Storage::fake deja los archivos del último escenario (la prueba de memoria, 120 MB): se borran aquí.
        foreach (['public', 'gcs', 'legacy_v1', 'local'] as $disco) {
            File::deleteDirectory(storage_path("framework/testing/disks/{$disco}"));
        }
        if (isset($this->pdfAseguradora)) {
            @unlink(storage_path('app/'.$this->pdfAseguradora));
        }
    }

    protected function usuarioCopia(string $alias, string $rol, Organization $org, string $membresia = 'member'): User
    {
        $u = User::factory()->create([
            'name' => 'Usuario '.$alias, 'email' => "{$alias}@example.test", 'is_onboarding_complete' => true, 'is_active' => true,
            'current_organization_id' => $org->id,
        ]);
        $u->assignRole($rol);
        $u->organizations()->attach($org->id, ['role' => $membresia]);

        return $u;
    }

    protected function fichaMedico(User $u, Organization $org, string $nombre, string $apellido): int
    {
        return (int) DB::table('doctors')->insertGetId([
            'organization_id' => $org->id, 'user_id' => $u->id, 'first_name' => $nombre, 'paternal_last_name' => $apellido,
            'professional_license' => (string) random_int(1000000, 9999999), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    protected function pacienteCopia(Organization $org, User $titular, array $extra = []): Patient
    {
        $p = Patient::factory()->create(['organization_id' => $org->id, 'created_by_user_id' => $titular->id, 'curp' => null, 'email' => null] + $extra);
        $p->doctors()->attach($titular->id, ['role' => 'owner', 'access_granted_at' => now(), 'permissions' => json_encode(['view_all_consultations' => true])]);

        return $p;
    }

    protected function consulta(Patient $p, User $autor, ?int $doctorId, string $motivo): Consultation
    {
        return Consultation::withoutGlobalScopes()->create([
            'organization_id' => $p->organization_id, 'patient_id' => $p->id, 'doctor_id' => $doctorId, 'created_by_user_id' => $autor->id,
            'consulted_at' => now()->subDays(3)->format('Y-m-d H:i:s'), 'reason' => $motivo,
            'subjective' => '<p>Refiere dolor <strong>ficticio</strong></p><img src=x onerror="alert(1)">', 'plan' => 'Plan ficticio',
            'pulse' => 72, 'bp_systolic' => 120, 'bp_diastolic' => 80,
        ]);
    }

    /** Un registro en cada tabla del inventario y un archivo en cada disco, para el paciente de la médica A. */
    protected function llenarPacienteCompleto(): void
    {
        $p = $this->pacienteA->id;
        $org = $this->orgA->id;
        $c = $this->consultaA->id;
        $a = $this->medicaA->id;
        $now = now();
        $t = ['created_at' => $now, 'updated_at' => $now];

        Storage::disk('public')->put('patient-photos/perfil-ficticio.jpg', 'foto ficticia');
        Storage::disk('public')->put("clinical_photos/{$p}/foto-consulta.jpg", 'imagen ficticia');
        Storage::disk('public')->put('consultations/adjunto-ficticio.pdf', '%PDF-1.4 adjunto ficticio');
        Storage::disk('public')->put("dermatomes/patients/{$p}/esquema.png", 'png ficticio');
        Storage::disk('public')->put('resultados/laboratorio-ficticio.pdf', '%PDF-1.4 laboratorio ficticio');
        Storage::disk('public')->put('resultados/resumen-ia-ficticio.pdf', '%PDF-1.4 resumen ficticio');
        Storage::disk('public')->put('recursos/guia-ficticia.pdf', '%PDF-1.4 guia ficticia');
        Storage::disk('public')->put('radiologia/informe-ficticio.pdf', '%PDF-1.4 informe ficticio');
        Storage::disk('gcs')->put("clinical_media/{$p}/video-ficticio.mp4", 'mp4 ficticio');
        Storage::disk('gcs')->put('radiology/estudio-ficticio.zip', 'zip ficticio');
        Storage::disk('gcs')->put('archivos-medicos/nota-ficticia.pdf', '%PDF-1.4 nota ficticia');
        Storage::disk('gcs')->put('nutrition/plan-ficticio.pdf', '%PDF-1.4 plan ficticio');
        Storage::disk('legacy_v1')->put('driveg/IMG-FICTICIA.jpg', 'imagen legacy ficticia');
        Storage::disk('legacy_v1')->put('archivos/777001/lab-legacy.pdf', '%PDF-1.4 legacy ficticio');
        Storage::disk('legacy_v1')->put('imagenes/pacientes/777001/perfil.jpeg', 'perfil legacy ficticio');
        Storage::disk('local')->put("biosignals/patients/{$p}/ecg-ficticio.edf", 'edf ficticio');
        $this->pdfAseguradora = 'insurance_reports/pruebas-copia-'.Str::random(8).'.pdf';
        File::ensureDirectoryExists(dirname(storage_path('app/'.$this->pdfAseguradora)));
        file_put_contents(storage_path('app/'.$this->pdfAseguradora), '%PDF-1.4 aseguradora ficticia');

        Schema::disableForeignKeyConstraints();

        DB::table('patient_antecedents')->insert(['organization_id' => $org, 'patient_id' => $p, 'antecedent_type' => 'PATOLOGICO', 'description' => 'Antecedente ficticio'] + $t);
        DB::table('patient_allergies')->insert(['organization_id' => $org, 'patient_id' => $p, 'allergy_type' => 'MEDICAMENTO', 'allergen' => 'Alergeno ficticio', 'is_active' => 1] + $t);
        DB::table('patient_medications')->insert(['patient_id' => $p, 'name' => 'Medicamento ficticio'] + $t);
        DB::table('patient_vaccines')->insert(['patient_id' => $p, 'vaccine_name' => 'Vacuna ficticia', 'lot_number' => 'L-001'] + $t);
        DB::table('patient_procedures')->insert(['organization_id' => $org, 'patient_id' => $p, 'name' => 'Procedimiento ficticio'] + $t);
        DB::table('patient_measurements')->insert(['patient_id' => $p, 'type' => 'weight', 'value' => 70, 'measured_at' => $now] + $t);
        DB::table('patient_anthropometrics')->insert(['patient_id' => $p, 'weight_kg' => 70] + $t);
        DB::table('patient_insurances')->insert(['patient_id' => $p, 'insurance_company' => 'Aseguradora ficticia'] + $t);
        DB::table('tax_profiles')->insert(['patient_id' => $p, 'tax_id' => 'XAXX010101000', 'legal_name' => 'Razon ficticia'] + $t);
        DB::table('psych_crisis_flags')->insert(['organization_id' => $org, 'patient_id' => $p, 'level' => 'bajo', 'detected_at' => $now] + $t);

        DB::table('consultation_diagnoses')->insert(['consultation_id' => $c, 'code' => 'Z00', 'description' => 'Diagnostico ficticio CIE-10'] + $t);
        DB::table('consultation_diagnoses_cie11')->insert(['organization_id' => $org, 'consultation_id' => $c, 'cie11_code' => 'QA00', 'cie11_title' => 'Diagnostico ficticio CIE-11'] + $t);
        DB::table('consultation_diagnoses_custom')->insert(['organization_id' => $org, 'consultation_id' => $c, 'title' => 'Diagnostico personal ficticio'] + $t);
        $catalogo = DB::table('medical_catalogs')->insertGetId(['code' => 'F00', 'description' => 'Catalogo ficticio', 'type' => 'PERSONAL'] + $t);
        DB::table('consultation_medical_catalog')->insert(['consultation_id' => $c, 'medical_catalog_id' => $catalogo] + $t);
        DB::table('consultation_prescriptions')->insert(['consultation_id' => $c, 'medication' => 'Receta ficticia 500 mg', 'dosage' => '1 tableta'] + $t);
        DB::table('consultation_orders')->insert(['consultation_id' => $c, 'type' => 'Otro', 'content' => '<p>Orden ficticia</p>'] + $t);
        DB::table('consultation_study_orders')->insert(['consultation_id' => $c, 'study_name' => 'Estudio ficticio'] + $t);
        DB::table('consultation_vaccines')->insert(['consultation_id' => $c, 'vaccine_name' => 'Vacuna en consulta', 'dose_type' => 'unica', 'application_date' => $now->toDateString()] + $t);
        DB::table('consultation_surgical_notes')->insert(['consultation_id' => $c, 'surgeon' => 'Cirujano ficticio'] + $t);
        $padecimiento = DB::table('present_illnesses')->insertGetId(['consultation_id' => $c, 'complaint' => 'Padecimiento ficticio'] + $t);
        DB::table('present_illness_extras')->insert(['present_illness_id' => $padecimiento, 'details' => json_encode(['detalle' => 'ficticio'])] + $t);
        DB::table('medical_reports')->insert(['consultation_id' => $c, 'template_id' => 999999] + $t);
        DB::table('consultation_insurance_reports')->insert(['consultation_id' => $c, 'user_id' => $a, 'aseguradora_key' => 'FIC', 'aseguradora_name' => 'Aseguradora ficticia', 'pdf_path' => $this->pdfAseguradora, 'pdf_filename' => 'informe-aseguradora.pdf'] + $t);
        DB::table('consultation_addendums')->insert(['consultation_id' => $c, 'created_by_user_id' => $a, 'content' => 'Nota aclaratoria ficticia', 'ip_address' => '10.0.0.1'] + $t);
        DB::table('consultation_versions')->insert(['consultation_id' => $c, 'version' => 1, 'snapshot' => json_encode(['reason' => 'Version anterior ficticia']), 'edited_by_user_id' => $a, 'edit_reason' => 'Correccion ficticia', 'ip_address' => '10.0.0.4', 'user_agent' => 'Navegador ficticio 4'] + $t);
        DB::table('consultation_images')->insert(['consultation_id' => $c, 'path' => "clinical_photos/{$p}/foto-consulta.jpg", 'notes' => 'Foto ficticia'] + $t);
        DB::table('consultation_images')->insert(['consultation_id' => $c, 'path' => 'legacy/IMG-FICTICIA', 'legacy_drive_filename' => 'IMG-FICTICIA.jpg'] + $t);

        $archivoResultado = DB::table('stored_files')->insertGetId(['uploaded_by_user_id' => $a, 'disk' => 'public', 'path' => 'resultados/laboratorio-ficticio.pdf', 'original_name' => 'Laboratorio de Paciente Completo.pdf', 'mime_type' => 'application/pdf'] + $t);
        $archivoResumen = DB::table('stored_files')->insertGetId(['uploaded_by_user_id' => $a, 'disk' => 'public', 'path' => 'resultados/resumen-ia-ficticio.pdf', 'original_name' => 'resumen.pdf', 'mime_type' => 'application/pdf'] + $t);
        DB::table('clinical_results')->insert(['organization_id' => $org, 'patient_id' => $p, 'consultation_id' => $c, 'title' => 'Biometria ficticia', 'file_id' => $archivoResultado, 'ai_summary_file_id' => $archivoResumen, 'numeric_value' => 5.5, 'unit' => 'mg/dl'] + $t);
        DB::table('clinical_results')->insert(['organization_id' => $org, 'patient_id' => $p, 'title' => 'Resultado legacy ficticio', 'legacy_filename' => 'lab-legacy.pdf'] + $t);
        $tipoObs = DB::table('observation_types')->insertGetId(['code' => 'fic', 'name' => 'Observacion ficticia'] + $t);
        DB::table('clinical_observations')->insert(['patient_id' => $p, 'consultation_id' => $c, 'observation_type_id' => $tipoObs, 'value_number' => 1] + $t);

        DB::table('consultation_files')->insert(['consultation_id' => $c, 'patient_id' => $p, 'file_path' => 'consultations/adjunto-ficticio.pdf', 'file_name' => 'Adjunto de Paciente Completo.pdf', 'file_type' => 'application/pdf'] + $t);
        DB::table('consultation_files')->insert(['consultation_id' => $c, 'patient_id' => $p, 'file_path' => 'consultations/no-existe.pdf', 'file_name' => 'perdido.pdf', 'file_type' => 'application/pdf'] + $t);
        DB::table('consultation_files')->insert(['consultation_id' => $this->consultaDeB->id, 'patient_id' => $p, 'file_path' => 'consultations/adjunto-ficticio.pdf', 'file_name' => 'Adjunto de B.pdf', 'file_type' => 'application/pdf'] + $t);
        $media = DB::table('clinical_media')->insertGetId(['patient_id' => $p, 'consultation_id' => $c, 'disk' => 'gcs', 'path' => "clinical_media/{$p}/video-ficticio.mp4", 'mime_type' => 'video/mp4', 'size_bytes' => 12, 'created_by_user_id' => $a, 'media_type' => 'other'] + $t);
        DB::table('visual_artifacts')->insert(['patient_id' => $p, 'consultation_id' => $c, 'specialty_code' => 'fic', 'artifact_type' => 'esquema', 'payload' => json_encode(['trazo' => 'ficticio']), 'preview_media_id' => $media] + $t);
        DB::table('biosignal_studies')->insert(['patient_id' => $p, 'organization_id' => $org, 'file_type' => 'edf', 'original_filename' => 'ecg-ficticio.edf', 'disk' => 'local', 'storage_path' => "biosignals/patients/{$p}/ecg-ficticio.edf", 'uploaded_by' => $a, 'status' => 'processed', 'processed_data' => json_encode(['canales' => 3])] + $t);

        $carga = DB::table('radiology_uploads')->insertGetId(['organization_id' => $org, 'patient_id' => $p, 'consultation_id' => $c, 'uploaded_by_user_id' => $a, 'upload_uuid' => (string) Str::uuid(), 'status' => 'completed', 'original_name' => 'estudio.zip', 'file_disk' => 'gcs', 'file_path' => 'radiology/estudio-ficticio.zip',
            'studies_json' => json_encode([['study_instance_uid' => '1.2.826.0.1.999', 'pacs_host' => 'pacs.ejemplo.test', 'pacs_url' => 'https://usuario:secreto-pacs@pacs.ejemplo.test/v', 'pacs_url_enc' => 'cifrado-ficticio']])] + $t);
        $archivoInforme = DB::table('stored_files')->insertGetId(['uploaded_by_user_id' => $a, 'disk' => 'public', 'path' => 'radiologia/informe-ficticio.pdf', 'original_name' => 'informe.pdf', 'mime_type' => 'application/pdf'] + $t);
        $informe = DB::table('radiology_reports')->insertGetId(['organization_id' => $org, 'patient_id' => $p, 'radiology_upload_id' => $carga, 'stored_file_id' => $archivoInforme, 'findings_text' => 'Hallazgo ficticio'] + $t);
        DB::table('radiology_report_amendments')->insert(['radiology_report_id' => $informe, 'amended_by_user_id' => $a, 'reason' => 'Enmienda ficticia'] + $t);
        DB::table('radiology_ai_reports')->insert(['radiology_upload_id' => $carga, 'requested_by_user_id' => $a, 'requested_by_specialty' => 'fic', 'modality' => 'CR', 'body_part' => 'torax', 'report' => json_encode(['hallazgos' => 'Reporte IA ficticio']), 'ai_provider' => 'fic', 'ai_model' => 'fic'] + $t);

        $dermatoma = DB::table('dermatomes')->insertGetId(['code' => 'C5', 'region' => 'cervical', 'description' => 'Dermatoma ficticio', 'sort_order' => 1] + $t);
        $evaluacion = DB::table('dermatome_assessments')->insertGetId(['patient_id' => $p, 'doctor_id' => $a, 'organization_id' => $org, 'event_label' => 'Evaluacion ficticia', 'snapshot_url' => "dermatomes/patients/{$p}/esquema.png"] + $t);
        DB::table('dermatome_assessment_marks')->insert(['dermatome_assessment_id' => $evaluacion, 'dermatome_id' => $dermatoma, 'color' => '#000000', 'pain_level' => 3, 'pain_type' => 'sordo'] + $t);

        DB::table('issued_documents')->insert(['uuid' => (string) Str::uuid(), 'verification_token' => 'tokenverificacionficticio0000001', 'organization_id' => $org, 'issuer_user_id' => $a, 'patient_id' => $p, 'type' => 'prescription', 'series' => 'R', 'folio' => 1, 'folio_display' => 'R-000001',
            'snapshot' => json_encode(['content' => ['items' => []]]), 'canonical_string' => 'canonico ficticio', 'content_sha256' => str_repeat('a', 64), 'signature' => 'firma-ficticia', 'certificate_id' => 999999, 'certificate_serial' => 'SERIE', 'issued_at' => $now, 'status' => 'active'] + $t);

        DB::table('patient_consents')->insert(['organization_id' => $org, 'patient_id' => $p, 'purpose' => 'ia', 'status' => 'granted', 'version' => '1', 'decided_at' => $now] + $t);
        DB::table('patient_consent_events')->insert(['patient_id' => $p, 'purpose' => 'ia', 'status' => 'granted', 'version' => '1', 'channel' => 'portal', 'ip' => '10.0.0.5', 'created_at' => $now]);
        DB::table('patient_ai_consents')->insert(['organization_id' => $org, 'patient_id' => $p, 'module' => 'mip', 'version' => '1', 'granted_at' => $now] + $t);
        $aviso = DB::table('legal_documents')->insertGetId(['type' => 'privacy', 'version' => '1', 'title' => 'Aviso ficticio', 'view' => 'legal.ficticio', 'content_sha256' => str_repeat('b', 64), 'effective_from' => $now->toDateString()] + $t);
        DB::table('legal_acceptances')->insert(['legal_document_id' => $aviso, 'type' => 'privacy', 'version' => '1', 'patient_id' => $p, 'channel' => 'portal', 'accepted_at' => $now, 'ip' => '10.0.0.6', 'created_at' => $now]);

        DB::table('appointments')->insert(['user_id' => $a, 'doctor_id' => $this->doctorA, 'patient_id' => $p, 'title' => 'Cita ficticia', 'start' => $now, 'end' => $now->copy()->addHour(), 'status' => 'scheduled'] + $t);
        $recibo = DB::table('receipts')->insertGetId(['user_id' => $a, 'patient_id' => $p, 'consultation_id' => $c, 'folio' => 'REC-FIC-1', 'total_amount' => 500, 'issued_at' => $now] + $t);
        DB::table('receipt_items')->insert(['receipt_id' => $recibo, 'description' => 'Consulta ficticia', 'quantity' => 1, 'unit_price' => 500, 'subtotal' => 500]);
        DB::table('receipts')->insert(['user_id' => $this->medicoB->id, 'patient_id' => $p, 'folio' => 'REC-DE-B', 'total_amount' => 300, 'issued_at' => $now] + $t);
        DB::table('payments')->insert(['patient_id' => $p, 'consultation_id' => $c, 'doctor_id' => $this->doctorA, 'amount' => 500, 'currency' => 'MXN', 'status' => 'paid', 'payment_method' => 'cash'] + $t);

        $instrumento = DB::table('questionnaire_instruments')->insertGetId(['code' => 'FIC', 'name' => 'Cuestionario ficticio'] + $t);
        DB::table('questionnaire_applications')->insert(['consultation_id' => $c, 'questionnaire_instrument_id' => $instrumento, 'patient_id' => $p, 'organization_id' => $org, 'responses' => json_encode(['1' => 2])] + $t);
        DB::table('nutrition_plans')->insert(['patient_id' => $p, 'organization_id' => $org, 'created_by_user_id' => $a, 'title' => 'Plan ficticio', 'starts_on' => $now->toDateString(), 'ends_on' => $now->toDateString(), 'pdf_path' => 'nutrition/plan-ficticio.pdf'] + $t);
        DB::table('diet_plan_assignments')->insert(['organization_id' => $org, 'patient_id' => $p, 'consultation_id' => $c, 'created_by_user_id' => $a, 'snapshot' => json_encode(['dieta' => 'ficticia']), 'assigned_at' => $now] + $t);
        $sesion = DB::table('voice_dictation_sessions')->insertGetId(['session_uuid' => (string) Str::uuid(), 'consultation_id' => $c, 'patient_id' => $p, 'doctor_user_id' => $a, 'audio_gcs_uri' => 'gs://ficticio/audio.webm', 'transcription_raw' => 'Dictado ficticio', 'ai_provider' => 'fic', 'ai_model' => 'fic', 'status' => 'completed'] + $t);
        DB::table('voice_generated_documents')->insert(['voice_session_id' => $sesion, 'document_type' => 'soap_note', 'content' => json_encode(['nota' => 'Nota generada ficticia'])] + $t);
        DB::table('archivos_medicos')->insert(['paciente_id' => $p, 'consulta_id' => $c, 'tipo' => 'nota', 'ruta_archivo' => 'archivos-medicos/nota-ficticia.pdf', 'nombre_original' => 'nota.pdf', 'mime_type' => 'application/pdf', 'tamano_bytes' => 25] + $t);
        $archivoRecurso = DB::table('stored_files')->insertGetId(['uploaded_by_user_id' => $a, 'disk' => 'public', 'path' => 'recursos/guia-ficticia.pdf', 'original_name' => 'guia.pdf', 'mime_type' => 'application/pdf'] + $t);
        $recurso = DB::table('doctor_resources')->insertGetId(['user_id' => $a, 'organization_id' => $org, 'name' => 'Guia ficticia', 'file_id' => $archivoRecurso, 'is_active' => 1] + $t);
        DB::table('patient_resource_applications')->insert(['patient_id' => $p, 'doctor_resource_id' => $recurso, 'applied_by_user_id' => $a, 'applied_at' => $now] + $t);
        $arco = DB::table('arco_requests')->insertGetId(['folio' => 'ARCO-2026-000001', 'organization_id' => $org, 'patient_id' => $p, 'responsible_user_id' => $a, 'right' => 'access', 'description' => 'Solicitud ficticia', 'status' => 'received', 'received_at' => $now, 'response_due_on' => $now->toDateString()] + $t);
        DB::table('arco_request_events')->insert(['arco_request_id' => $arco, 'user_id' => $a, 'event' => 'received', 'ip' => '10.0.0.2', 'created_at' => $now]);
        DB::table('ai_provenance')->insert(['organization_id' => $org, 'patient_id' => $p, 'subject_type' => 'Consultation', 'subject_id' => $c, 'kind' => 'soap', 'ip' => '10.0.0.3'] + $t);
        DB::table('psychology_notes')->insert(['patient_id' => $p, 'user_id' => $a, 'consultation_date' => $now, 'subjective' => 'S ficticio', 'objective' => 'O ficticio', 'assessment' => 'A ficticio', 'plan' => 'P ficticio'] + $t);
        DB::table('psychology_notes')->insert(['patient_id' => $p, 'user_id' => $this->medicoB->id, 'consultation_date' => $now, 'subjective' => 'Nota de otro', 'objective' => 'x', 'assessment' => 'x', 'plan' => 'x'] + $t);

        DB::table('patient_record_views')->insert(['patient_id' => $p, 'user_id' => $this->medicoB->id, 'organization_id' => $org, 'action' => 'view_expediente', 'ip' => '10.9.9.9', 'user_agent' => 'Navegador ficticio', 'created_at' => $now]);
        DB::table('patient_access_logs')->insert(['patient_id' => $p, 'doctor_user_id' => $this->medicoB->id, 'action_by_user_id' => $a, 'action' => 'granted', 'role' => 'guest'] + $t);
        DB::table('audit_logs')->insert(['organization_id' => $org, 'actor_user_id' => $a, 'action' => 'patient.updated', 'entity_type' => 'Patient', 'entity_id' => $p, 'ip_address' => '10.8.8.8', 'created_at' => $now]);
        DB::table('audit_logs')->insert(['organization_id' => $org, 'actor_user_id' => $a, 'action' => 'consultation.updated', 'entity_type' => 'Consultation', 'entity_id' => $c, 'created_at' => $now]);
        DB::table('patient_consultation_access_requests')->insert(['patient_id' => $p, 'requester_id' => $this->medicoB->id, 'status' => 'approved'] + $t);

        Schema::enableForeignKeyConstraints();
    }

    /** Pide la copia como $user (la cola es sync en pruebas: al volver, ya terminó). */
    protected function pedirCopia(User $user, string $clave = self::CLAVE): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($user)->post(route('v2.copia-completa.store'), [
            'password' => $clave, 'password_confirmation' => $clave, 'consent' => true,
        ]);
    }

    protected function ultimaCopia(User $user): FullRecordExport
    {
        return FullRecordExport::query()->where('user_id', $user->id)->latest('id')->firstOrFail();
    }

    protected function abrirZip(FullRecordExport $copia, ?string $clave = self::CLAVE): ZipArchive
    {
        $zip = new ZipArchive;
        $this->assertTrue($zip->open((string) $copia->packagePath()), 'El ZIP de la copia no abre');
        if ($clave !== null) {
            $zip->setPassword($clave);
        }

        return $zip;
    }

    /** @return array<string, mixed> el índice del visor */
    protected function indice(ZipArchive $zip): array
    {
        $json = $zip->getFromName('datos/indice.json');
        $this->assertNotFalse($json, 'Falta datos/indice.json');

        return json_decode($json, true);
    }

    /** @return array<string, mixed>|null el expediente.json del paciente con ese nombre */
    protected function expedienteDe(ZipArchive $zip, Patient $p): ?array
    {
        foreach ($this->indice($zip)['pacientes'] as $entrada) {
            $expediente = json_decode((string) $zip->getFromName("pacientes/{$entrada['carpeta']}/expediente.json"), true);
            if ((int) ($expediente['paciente']['id'] ?? 0) === (int) $p->id) {
                return $expediente;
            }
        }

        return null;
    }
}
