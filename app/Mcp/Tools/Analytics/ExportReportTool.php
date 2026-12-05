<?php

namespace App\Mcp\Tools\Analytics;

use App\Mcp\Concerns\AuditsToolUsage;
use App\Models\Consultation;
use App\Models\Patient;
use App\Models\Receipt;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('export-report')]
#[Title('Export Report')]
#[Description('Genera un reporte en formato texto con datos compilados. Tipos: consultations (consultas por período), patients (resumen demográfico), revenue (ingresos). Ideal para copiar/pegar o alimentar otros análisis.')]
#[IsReadOnly]
class ExportReportTool extends Tool
{
    use AuditsToolUsage;

    public function schema(JsonSchema $schema): array
    {
        return [
            'report_type' => $schema->string('Tipo de reporte: consultations, patients, revenue'),
            'start_date' => $schema->string('Fecha de inicio en formato Y-m-d (obligatorio para consultations y revenue)'),
            'end_date' => $schema->string('Fecha de fin en formato Y-m-d (obligatorio para consultations y revenue)'),
        ];
    }

    public function handle(Request $request): Response
    {
        $startTime = microtime(true);
        $input = [
            'report_type' => $request->string('report_type'),
            'start_date' => $request->string('start_date'),
            'end_date' => $request->string('end_date'),
        ];

        try {
            $user = $request->user();

            if (! $user) {
                $this->audit($request, 'analytics', 'export-report', $input, false, 'Usuario no autenticado', $this->elapsed($startTime));

                return Response::error('Usuario no autenticado.');
            }

            $reportType = $input['report_type'];

            if (! in_array($reportType, ['consultations', 'patients', 'revenue'])) {
                $this->audit($request, 'analytics', 'export-report', $input, false, 'Tipo de reporte inválido', $this->elapsed($startTime));

                return Response::error("Tipo de reporte inválido: '{$reportType}'. Valores permitidos: consultations, patients, revenue.");
            }

            $orgId = $user->current_organization_id;

            $report = match ($reportType) {
                'consultations' => $this->buildConsultationsReport($user, $orgId, $input),
                'patients' => $this->buildPatientsReport($orgId),
                'revenue' => $this->buildRevenueReport($user, $input),
            };

            $this->audit($request, 'analytics', 'export-report', $input, true, null, $this->elapsed($startTime));

            return Response::text($report);
        } catch (\Throwable $e) {
            return $this->toolFailure($request, 'analytics', 'export-report', $input, $e, $this->elapsed($startTime), "Error generando reporte");
        }
    }

    private function buildConsultationsReport($user, ?int $orgId, array $input): string
    {
        $startDate = $input['start_date'] ? Carbon::parse($input['start_date'])->startOfDay() : Carbon::now()->subMonths(3)->startOfDay();
        $endDate = $input['end_date'] ? Carbon::parse($input['end_date'])->endOfDay() : Carbon::now()->endOfDay();

        $lines = [];
        $lines[] = '=============================================================';
        $lines[] = '  REPORTE DE CONSULTAS — EXCLIE EMR';
        $lines[] = '=============================================================';
        $lines[] = "  Generado: " . now()->format('d/m/Y H:i:s');
        $lines[] = "  Usuario: {$user->name} ({$user->email})";
        $lines[] = "  Período: {$startDate->format('d/m/Y')} — {$endDate->format('d/m/Y')}";
        $lines[] = '-------------------------------------------------------------';
        $lines[] = '';

        if (! $orgId) {
            $lines[] = '  [!] Usuario sin organización activa. No se pueden obtener datos.';

            return implode("\n", $lines);
        }

        // Total de consultas
        $total = Consultation::query()
            ->where('organization_id', $orgId)
            ->whereBetween('consulted_at', [$startDate, $endDate])
            ->whereNull('deleted_at')
            ->count();

        $daysDiff = max($startDate->diffInDays($endDate), 1);

        $lines[] = "  RESUMEN GENERAL";
        $lines[] = "  ---------------";
        $lines[] = "  Total de consultas:       {$total}";
        $lines[] = "  Promedio diario:          " . round($total / $daysDiff, 2);
        $lines[] = "  Días en el período:       {$daysDiff}";
        $lines[] = '';

        // Por mes
        $byMonth = Consultation::query()
            ->where('organization_id', $orgId)
            ->whereBetween('consulted_at', [$startDate, $endDate])
            ->whereNull('deleted_at')
            ->select(
                DB::raw("DATE_FORMAT(consulted_at, '%Y-%m') as mes"),
                DB::raw('COUNT(*) as total')
            )
            ->groupBy('mes')
            ->orderBy('mes')
            ->get();

        if ($byMonth->isNotEmpty()) {
            $lines[] = "  POR MES";
            $lines[] = "  -------";
            $lines[] = sprintf("  %-12s %s", 'Mes', 'Consultas');
            $lines[] = "  " . str_repeat('-', 25);
            foreach ($byMonth as $row) {
                $lines[] = sprintf("  %-12s %d", $row->mes, $row->total);
            }
            $lines[] = '';
        }

        // Por doctor
        $byDoctor = Consultation::query()
            ->where('consultations.organization_id', $orgId)
            ->whereBetween('consultations.consulted_at', [$startDate, $endDate])
            ->whereNull('consultations.deleted_at')
            ->join('doctors', 'consultations.doctor_id', '=', 'doctors.id')
            ->join('users', 'doctors.user_id', '=', 'users.id')
            ->select(
                DB::raw("CONCAT(users.first_name, ' ', COALESCE(users.last_name_paternal, '')) as nombre"),
                DB::raw('COUNT(*) as total')
            )
            ->groupBy('users.first_name', 'users.last_name_paternal')
            ->orderByDesc('total')
            ->get();

        if ($byDoctor->isNotEmpty()) {
            $lines[] = "  POR DOCTOR";
            $lines[] = "  ----------";
            $lines[] = sprintf("  %-30s %s", 'Doctor', 'Consultas');
            $lines[] = "  " . str_repeat('-', 42);
            foreach ($byDoctor as $row) {
                $lines[] = sprintf("  %-30s %d", trim($row->nombre), $row->total);
            }
            $lines[] = '';
        }

        $lines[] = '=============================================================';
        $lines[] = '  Fin del reporte';
        $lines[] = '=============================================================';

        return implode("\n", $lines);
    }

    private function buildPatientsReport(?int $orgId): string
    {
        $lines = [];
        $lines[] = '=============================================================';
        $lines[] = '  REPORTE DE PACIENTES — EXCLIE EMR';
        $lines[] = '=============================================================';
        $lines[] = "  Generado: " . now()->format('d/m/Y H:i:s');
        $lines[] = '-------------------------------------------------------------';
        $lines[] = '';

        if (! $orgId) {
            $lines[] = '  [!] Usuario sin organización activa. No se pueden obtener datos.';

            return implode("\n", $lines);
        }

        $total = Patient::query()
            ->where('organization_id', $orgId)
            ->whereNull('deleted_at')
            ->count();

        $lines[] = "  RESUMEN GENERAL";
        $lines[] = "  ---------------";
        $lines[] = "  Total de pacientes activos: {$total}";
        $lines[] = '';

        // Por sexo
        $bySex = Patient::query()
            ->where('organization_id', $orgId)
            ->whereNull('deleted_at')
            ->select('sex', DB::raw('COUNT(*) as total'))
            ->groupBy('sex')
            ->get();

        $lines[] = "  POR SEXO";
        $lines[] = "  --------";
        foreach ($bySex as $row) {
            $sexLabel = match ($row->sex) {
                'M' => 'Masculino',
                'F' => 'Femenino',
                default => 'Sin dato',
            };
            $pct = $total > 0 ? round(($row->total / $total) * 100, 1) : 0;
            $lines[] = "  {$sexLabel}: {$row->total} ({$pct}%)";
        }
        $lines[] = '';

        // Por grupo de edad
        $ageGroups = Patient::query()
            ->where('organization_id', $orgId)
            ->whereNull('deleted_at')
            ->whereNotNull('birth_date')
            ->select(DB::raw("
                CASE
                    WHEN TIMESTAMPDIFF(YEAR, birth_date, CURDATE()) BETWEEN 0 AND 17 THEN '0-17 (Pediátrico)'
                    WHEN TIMESTAMPDIFF(YEAR, birth_date, CURDATE()) BETWEEN 18 AND 30 THEN '18-30 (Adulto joven)'
                    WHEN TIMESTAMPDIFF(YEAR, birth_date, CURDATE()) BETWEEN 31 AND 45 THEN '31-45 (Adulto)'
                    WHEN TIMESTAMPDIFF(YEAR, birth_date, CURDATE()) BETWEEN 46 AND 60 THEN '46-60 (Adulto maduro)'
                    WHEN TIMESTAMPDIFF(YEAR, birth_date, CURDATE()) > 60 THEN '61+ (Adulto mayor)'
                    ELSE 'Sin dato'
                END as grupo_edad
            "), DB::raw('COUNT(*) as total'))
            ->groupBy('grupo_edad')
            ->orderByRaw("FIELD(grupo_edad, '0-17 (Pediátrico)', '18-30 (Adulto joven)', '31-45 (Adulto)', '46-60 (Adulto maduro)', '61+ (Adulto mayor)', 'Sin dato')")
            ->get();

        $lines[] = "  POR GRUPO DE EDAD";
        $lines[] = "  -----------------";
        $lines[] = sprintf("  %-28s %8s %8s", 'Grupo', 'Total', '%');
        $lines[] = "  " . str_repeat('-', 48);
        foreach ($ageGroups as $row) {
            $pct = $total > 0 ? round(($row->total / $total) * 100, 1) : 0;
            $lines[] = sprintf("  %-28s %8d %7s%%", $row->grupo_edad, $row->total, $pct);
        }
        $lines[] = '';

        // Top estados
        $topStates = Patient::query()
            ->where('patients.organization_id', $orgId)
            ->whereNull('patients.deleted_at')
            ->whereNotNull('patients.address_state_id')
            ->join('mx_states', 'patients.address_state_id', '=', 'mx_states.id')
            ->select('mx_states.name as estado', DB::raw('COUNT(*) as total'))
            ->groupBy('mx_states.name')
            ->orderByDesc('total')
            ->limit(10)
            ->get();

        if ($topStates->isNotEmpty()) {
            $lines[] = "  TOP 10 ESTADOS";
            $lines[] = "  --------------";
            $lines[] = sprintf("  %-25s %8s", 'Estado', 'Pacientes');
            $lines[] = "  " . str_repeat('-', 36);
            foreach ($topStates as $row) {
                $lines[] = sprintf("  %-25s %8d", $row->estado, $row->total);
            }
            $lines[] = '';
        }

        // Pacientes nuevos últimos 12 meses
        $newByMonth = Patient::query()
            ->where('organization_id', $orgId)
            ->whereNull('deleted_at')
            ->where('created_at', '>=', Carbon::now()->subYear())
            ->select(
                DB::raw("DATE_FORMAT(created_at, '%Y-%m') as mes"),
                DB::raw('COUNT(*) as total')
            )
            ->groupBy('mes')
            ->orderBy('mes')
            ->get();

        if ($newByMonth->isNotEmpty()) {
            $lines[] = "  PACIENTES NUEVOS (ÚLTIMOS 12 MESES)";
            $lines[] = "  ------------------------------------";
            $lines[] = sprintf("  %-12s %s", 'Mes', 'Nuevos');
            $lines[] = "  " . str_repeat('-', 22);
            foreach ($newByMonth as $row) {
                $lines[] = sprintf("  %-12s %d", $row->mes, $row->total);
            }
            $lines[] = '';
        }

        $lines[] = '=============================================================';
        $lines[] = '  Fin del reporte';
        $lines[] = '=============================================================';

        return implode("\n", $lines);
    }

    private function buildRevenueReport($user, array $input): string
    {
        $startDate = $input['start_date'] ? Carbon::parse($input['start_date'])->startOfDay() : Carbon::now()->subYear()->startOfDay();
        $endDate = $input['end_date'] ? Carbon::parse($input['end_date'])->endOfDay() : Carbon::now()->endOfDay();

        $lines = [];
        $lines[] = '=============================================================';
        $lines[] = '  REPORTE DE INGRESOS — EXCLIE EMR';
        $lines[] = '=============================================================';
        $lines[] = "  Generado: " . now()->format('d/m/Y H:i:s');
        $lines[] = "  Usuario: {$user->name} ({$user->email})";
        $lines[] = "  Período: {$startDate->format('d/m/Y')} — {$endDate->format('d/m/Y')}";
        $lines[] = '-------------------------------------------------------------';
        $lines[] = '';

        // Totales
        $totals = Receipt::query()
            ->where('user_id', $user->id)
            ->whereBetween('issued_at', [$startDate, $endDate])
            ->select(
                DB::raw('COUNT(*) as total_recibos'),
                DB::raw('COALESCE(SUM(total_amount), 0) as ingreso_total'),
                DB::raw('COALESCE(AVG(total_amount), 0) as ingreso_promedio'),
                DB::raw('COALESCE(MIN(total_amount), 0) as ingreso_minimo'),
                DB::raw('COALESCE(MAX(total_amount), 0) as ingreso_maximo')
            )
            ->first();

        $lines[] = "  RESUMEN GENERAL";
        $lines[] = "  ---------------";
        $lines[] = "  Total de recibos:         {$totals->total_recibos}";
        $lines[] = "  Ingreso total:            $" . number_format((float) $totals->ingreso_total, 2) . " MXN";
        $lines[] = "  Ingreso promedio/recibo:  $" . number_format((float) $totals->ingreso_promedio, 2) . " MXN";
        $lines[] = "  Recibo mínimo:            $" . number_format((float) $totals->ingreso_minimo, 2) . " MXN";
        $lines[] = "  Recibo máximo:            $" . number_format((float) $totals->ingreso_maximo, 2) . " MXN";
        $lines[] = '';

        // Por mes
        $byMonth = Receipt::query()
            ->where('user_id', $user->id)
            ->whereBetween('issued_at', [$startDate, $endDate])
            ->select(
                DB::raw("DATE_FORMAT(issued_at, '%Y-%m') as mes"),
                DB::raw('COUNT(*) as recibos'),
                DB::raw('SUM(total_amount) as ingreso')
            )
            ->groupBy('mes')
            ->orderBy('mes')
            ->get();

        if ($byMonth->isNotEmpty()) {
            $lines[] = "  POR MES";
            $lines[] = "  -------";
            $lines[] = sprintf("  %-12s %10s %18s", 'Mes', 'Recibos', 'Ingreso');
            $lines[] = "  " . str_repeat('-', 44);
            foreach ($byMonth as $row) {
                $lines[] = sprintf(
                    "  %-12s %10d  $%15s",
                    $row->mes,
                    $row->recibos,
                    number_format((float) $row->ingreso, 2)
                );
            }
            $lines[] = '';
        }

        // Por método de pago
        $byMethod = Receipt::query()
            ->where('user_id', $user->id)
            ->whereBetween('issued_at', [$startDate, $endDate])
            ->select(
                DB::raw("COALESCE(payment_method, 'Sin especificar') as metodo"),
                DB::raw('COUNT(*) as recibos'),
                DB::raw('SUM(total_amount) as ingreso')
            )
            ->groupBy('metodo')
            ->orderByDesc('ingreso')
            ->get();

        if ($byMethod->isNotEmpty()) {
            $lines[] = "  POR MÉTODO DE PAGO";
            $lines[] = "  ------------------";
            $lines[] = sprintf("  %-20s %10s %18s", 'Método', 'Recibos', 'Ingreso');
            $lines[] = "  " . str_repeat('-', 52);
            foreach ($byMethod as $row) {
                $lines[] = sprintf(
                    "  %-20s %10d  $%15s",
                    $row->metodo,
                    $row->recibos,
                    number_format((float) $row->ingreso, 2)
                );
            }
            $lines[] = '';
        }

        $lines[] = '=============================================================';
        $lines[] = '  Fin del reporte';
        $lines[] = '=============================================================';

        return implode("\n", $lines);
    }

    private function elapsed(float $startTime): int
    {
        return (int) ((microtime(true) - $startTime) * 1000);
    }
}
