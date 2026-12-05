<?php

use Laravel\Mcp\Facades\Mcp;

/*
|--------------------------------------------------------------------------
| MCP (Model Context Protocol) Routes
|--------------------------------------------------------------------------
|
| Tres servidores MCP para que clientes IA interactúen con Exclie:
| - DevServer:       herramientas de desarrollo (solo local/staging)
| - EmrServer:       datos clínicos (médicos autenticados)
| - AnalyticsServer: reportes y KPIs (administradores)
|
*/

// Servidor DevOps & Debug — solo en local/staging, con MCP_DEV_ENABLED=true y para Super Admin: lee la
// configuración (con sus llaves) y los registros, así que nunca se abre a cualquier token.
if (app()->environment('local', 'staging') && (bool) config('app.mcp_dev_enabled')) {
    Mcp::web('/mcp/dev', \App\Mcp\Servers\DevServer::class)
        ->middleware(['auth:sanctum', 'role:Super Admin']);
}

// Servidor Clínico EMR — requiere auth y rol clínico (gate ia-clinica, ClinicalAiAccess; revisión del 2026-11-28).
// Los únicos tokens Sanctum que emite el sistema son de la app del paciente: sin el gate, uno de ellos llegaba aquí.
Mcp::web('/mcp/emr', \App\Mcp\Servers\EmrServer::class)
    ->middleware(['auth:sanctum', 'ia.rol:clinica']);

// Servidor Analytics — requiere auth + rol admin
// P1-4 (2026-11-02): reportes de toda la organización (ingresos, demografía) solo para administradores.
Mcp::web('/mcp/analytics', \App\Mcp\Servers\AnalyticsServer::class)
    ->middleware(['auth:sanctum', 'role:Super Admin|Administrador']);
