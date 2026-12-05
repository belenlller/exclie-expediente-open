<?php

declare(strict_types=1);

namespace App\Console\Commands\Exclie;

use App\Domain\Clinical\Actions\SyncNutritionAnthropometryAction;
use App\Domain\Clinical\Services\PatientPanelService;
use App\Models\Consultation;
use App\Models\Patient;
use App\Models\PatientAnthropometric;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Diagnóstico del Panel del paciente (/v2/patients/{id}/panel) y respaldo opcional.
 *
 *   php artisan exclie:panel-paciente {id}                       → SOLO LECTURA: dónde están los datos
 *   php artisan exclie:panel-paciente {id} --backfill            → simulación del respaldo (no escribe)
 *   php artisan exclie:panel-paciente {id} --backfill --confirm  → escribe (idempotente)
 *
 * Nunca imprime valores clínicos ni nombres: solo conteos y nombres de campos (PHI fuera de la terminal).
 *
 * El respaldo cubre el único caso en que el dato existe en el EMR pero el panel no lo ve: consultas de
 * Nutrición/Bariatría con `specialty_data.antropometria` cuya medición nunca llegó a
 * `patient_anthropometrics` (consultas anteriores a SyncNutritionAnthropometryAction o cargadas por
 * script). Solo crea/actualiza la medición; NO edita la consulta (NOM-004: las consultas cerradas no se
 * tocan). Idempotente por (patient_id, recorded_at).
 */
class PanelPacienteCommand extends Command
{
    protected $signature = 'exclie:panel-paciente
        {patient : ID del paciente}
        {--backfill : Calcula el respaldo de antropometría desde consultas de Nutrición}
        {--confirm : Con --backfill, escribe de verdad (sin esto es simulación)}';

    protected $description = 'Diagnóstico (solo lectura) del Panel del paciente y respaldo idempotente de antropometría';

    private const VITALS = ['pulse', 'bp_systolic', 'bp_diastolic', 'respiratory_rate', 'temperature_c', 'oxygen_saturation', 'glucose_mg_dl', 'weight_kg', 'height_m', 'bmi'];

    public function handle(PatientPanelService $panel, SyncNutritionAnthropometryAction $sync): int
    {
        // Sin usuario autenticado los global scopes no filtran: es una herramienta de operador.
        $patient = Patient::withoutGlobalScopes()->find((int) $this->argument('patient'));
        if (! $patient) {
            $this->error('Paciente no encontrado.');

            return self::FAILURE;
        }

        $this->info("Paciente #{$patient->id} · organización {$patient->organization_id}".($patient->deleted_at ? ' · DADO DE BAJA' : ''));

        $consultations = Consultation::withoutGlobalScopes()->where('patient_id', $patient->id)->whereNull('deleted_at')->get();

        // --- Consultas: qué columnas vitales traen y qué hay en specialty_data
        $rows = [];
        foreach (self::VITALS as $col) {
            $rows[] = [$col, $consultations->whereNotNull($col)->count()];
        }
        $this->line('');
        $this->line("Consultas (no borradas): {$consultations->count()}");
        $this->table(['Columna vital en consultations', 'Consultas con dato'], $rows);

        $specialty = $consultations->groupBy(fn ($c) => $c->specialty_code ?: '(sin especialidad)')->map->count();
        $this->table(['specialty_code', 'Consultas'], $specialty->map(fn ($n, $k) => [$k, $n])->values()->all());

        $jsonVitalKeys = [];
        foreach ($consultations as $c) {
            $sd = $c->specialty_data; // array_walk_recursive pide referencia: copia local del cast
            if (! is_array($sd)) {
                continue;
            }
            array_walk_recursive($sd, function ($v, $k) use (&$jsonVitalKeys) {
                if ($v !== null && $v !== '' && preg_match('/peso|weight|imc|bmi|talla|height|presion|tension|sistol|diastol|pulso|frecuencia|glucos|satur|temperat|cintura|waist/i', (string) $k)) {
                    $jsonVitalKeys[$k] = ($jsonVitalKeys[$k] ?? 0) + 1;
                }
            });
        }
        if ($jsonVitalKeys) {
            arsort($jsonVitalKeys);
            $this->line('Llaves con signos/somatometría dentro de specialty_data (el panel solo lee las de Nutrición vía antropometría):');
            $this->table(['Llave en specialty_data', 'Veces'], collect($jsonVitalKeys)->map(fn ($n, $k) => [$k, $n])->values()->all());
        }

        // --- Otras fuentes
        $ant = PatientAnthropometric::where('patient_id', $patient->id)->get();
        $this->table(['Fuente', 'Registros', 'Detalle'], [
            ['patient_anthropometrics', $ant->count(), 'peso '.$ant->whereNotNull('weight_kg')->count().' · talla '.$ant->whereNotNull('height_cm')->count().' · IMC '.$ant->whereNotNull('bmi')->count().' · cintura '.$ant->whereNotNull('waist_cm')->count()],
            ['patient_measurements (paciente)', DB::table('patient_measurements')->where('patient_id', $patient->id)->count(), DB::table('patient_measurements')->where('patient_id', $patient->id)->groupBy('type')->selectRaw('type, count(*) n')->pluck('n', 'type')->map(fn ($n, $t) => "{$t} {$n}")->implode(' · ')],
            ['clinical_results', DB::table('clinical_results')->where('patient_id', $patient->id)->whereNull('deleted_at')->count(), 'con valor numérico '.DB::table('clinical_results')->where('patient_id', $patient->id)->whereNull('deleted_at')->whereNotNull('numeric_value')->count().' · con archivo/enlace '.DB::table('clinical_results')->where('patient_id', $patient->id)->whereNull('deleted_at')->where(fn ($q) => $q->whereNotNull('file_id')->orWhereNotNull('link'))->count()],
            ['biosignal_studies', DB::table('biosignal_studies')->where('patient_id', $patient->id)->whereNull('deleted_at')->count(), ''],
            ['radiology_uploads', DB::table('radiology_uploads')->where('patient_id', $patient->id)->count(), 'completados '.DB::table('radiology_uploads')->where('patient_id', $patient->id)->where('status', 'completed')->count()],
            ['consultation_prescriptions', DB::table('consultation_prescriptions')->whereIn('consultation_id', $consultations->pluck('id'))->whereNull('deleted_at')->count(), ''],
        ]);

        // --- Lo que el panel va a mostrar (visión de quien ve todas las consultas)
        $data = $panel->build($patient, true, null);
        $this->line('Lo que muestra el panel (con acceso a todas las consultas):');
        $this->table(['Sección', 'Puntos / elementos'], [
            ['Peso', count($data['vitals']['weight'])],
            ['IMC', count($data['vitals']['bmi']).' (calculados: '.collect($data['vitals']['bmi'])->where('derived', true)->count().')'],
            ['Cintura', count($data['vitals']['waist'])],
            ['T/A', count($data['vitals']['bp'])],
            ['FC / Temp / SatO2 / Glucosa', count($data['vitals']['pulse']).' / '.count($data['vitals']['temp']).' / '.count($data['vitals']['sat']).' / '.count($data['vitals']['glucose'])],
            ['Reportado por el paciente (peso / T/A)', count($data['reported']['weight']).' / '.count($data['reported']['bp'])],
            ['Laboratorios con tendencia', count($data['labs']['trends'])],
            ['Otros resultados (texto/archivo)', count($data['labs']['recent'])],
            ['Estudios', count($data['studies'])],
            ['Receta más reciente', $data['treatment']['current'] ? count($data['treatment']['current']['items']).' medicamento(s)' : 'ninguna'],
        ]);

        // --- Respaldo
        $candidates = $consultations->filter(fn (Consultation $c) => $sync->block($c) !== null);
        $missing = $candidates->filter(fn (Consultation $c) => ! PatientAnthropometric::where('patient_id', $patient->id)
            ->where('recorded_at', $c->consulted_at ?? $c->created_at)->exists());

        $this->line("Consultas de Nutrición con antropometría: {$candidates->count()} · sin su medición en patient_anthropometrics: {$missing->count()}");

        if (! $this->option('backfill')) {
            $this->comment('Solo lectura. Para simular el respaldo: --backfill. Para escribir: --backfill --confirm.');

            return self::SUCCESS;
        }

        if ($missing->isEmpty()) {
            $this->info('Nada que respaldar: el panel ya ve toda la antropometría registrada en consultas.');

            return self::SUCCESS;
        }

        if (! $this->option('confirm')) {
            $this->warn("SIMULACIÓN: se crearían {$missing->count()} medición(es) en patient_anthropometrics (consultas #".$missing->pluck('id')->implode(', #').'). Nada se escribió.');

            return self::SUCCESS;
        }

        $written = DB::transaction(function () use ($missing, $sync) {
            $n = 0;
            foreach ($missing as $c) {
                if ($sync->upsertMeasurement($c)) {
                    $n++;
                }
            }

            return $n;
        }, attempts: 3);

        $this->info("Respaldo escrito: {$written} medición(es) en patient_anthropometrics. Volver a correrlo no duplica.");

        return self::SUCCESS;
    }
}
