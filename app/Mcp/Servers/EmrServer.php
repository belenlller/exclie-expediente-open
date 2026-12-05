<?php

namespace App\Mcp\Servers;

use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

#[Name('exclie-emr')]
#[Version('1.0.0')]
#[Instructions('Servidor MCP para Exclie EMR. Proporciona 14 herramientas clínicas para gestión de pacientes, consultas, citas, diagnósticos, recetas, resultados y más. Cumple con NOM-004-SSA3-2012. Todas las operaciones verifican acceso del doctor al paciente.')]
class EmrServer extends Server
{
    protected array $tools = [
        // --- Lectura / Búsqueda ---
        \App\Mcp\Tools\Emr\SearchPatientsTool::class,
        \App\Mcp\Tools\Emr\CheckPatientDuplicatesTool::class,
        \App\Mcp\Tools\Emr\GetPatientProfileTool::class,
        \App\Mcp\Tools\Emr\GetPatientConsultationsTool::class,
        \App\Mcp\Tools\Emr\GetPatientResultsTool::class,
        \App\Mcp\Tools\Emr\SearchCie11Tool::class,
        \App\Mcp\Tools\Emr\SearchMedicationsTool::class,
        \App\Mcp\Tools\Emr\GetTodayAgendaTool::class,
        \App\Mcp\Tools\Emr\GetPatientTimelineTool::class,
        \App\Mcp\Tools\Emr\GenerateAiSummaryTool::class,

        // --- Escritura ---
        \App\Mcp\Tools\Emr\CreateConsultationTool::class,
        \App\Mcp\Tools\Emr\UpdateConsultationTool::class,
        \App\Mcp\Tools\Emr\AddDiagnosisTool::class,
        \App\Mcp\Tools\Emr\CreatePrescriptionTool::class,
        \App\Mcp\Tools\Emr\CreateAppointmentTool::class,
    ];

    protected array $resources = [
        \App\Mcp\Resources\PatientResource::class,
        \App\Mcp\Resources\ConsultationResource::class,
        \App\Mcp\Resources\Cie11CatalogResource::class,
        \App\Mcp\Resources\MedicationCatalogResource::class,
        \App\Mcp\Resources\TemplateResource::class,
    ];

    protected array $prompts = [
        \App\Mcp\Prompts\ClinicalNotePrompt::class,
        \App\Mcp\Prompts\DifferentialDiagnosisPrompt::class,
        \App\Mcp\Prompts\TreatmentPlanPrompt::class,
        \App\Mcp\Prompts\ResultInterpretationPrompt::class,
        \App\Mcp\Prompts\PatientSummaryPrompt::class,
    ];
}
