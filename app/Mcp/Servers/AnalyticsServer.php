<?php

namespace App\Mcp\Servers;

use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

#[Name('exclie-analytics')]
#[Version('1.0.0')]
#[Instructions('Servidor de analytics para Exclie EMR. Proporciona KPIs, estadísticas clínicas, demográficas y financieras. Requiere rol de administrador.')]
class AnalyticsServer extends Server
{
    protected array $tools = [
        \App\Mcp\Tools\Analytics\GetDashboardKpisTool::class,
        \App\Mcp\Tools\Analytics\GetConsultationStatsTool::class,
        \App\Mcp\Tools\Analytics\GetPatientDemographicsTool::class,
        \App\Mcp\Tools\Analytics\GetRevenueReportTool::class,
        \App\Mcp\Tools\Analytics\GetAppointmentAnalyticsTool::class,
        \App\Mcp\Tools\Analytics\GetDiagnosisFrequencyTool::class,
        \App\Mcp\Tools\Analytics\GetSystemHealthTool::class,
        \App\Mcp\Tools\Analytics\ExportReportTool::class,
    ];
}
