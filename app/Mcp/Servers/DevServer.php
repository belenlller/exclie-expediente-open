<?php

namespace App\Mcp\Servers;

use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

#[Name('exclie-dev')]
#[Version('1.0.0')]
#[Instructions('Servidor de desarrollo para Exclie EMR. Proporciona herramientas para debugging, inspección de código, auditoría V1/V2 y estado del sistema. Solo disponible en local/staging.')]
class DevServer extends Server
{
    protected array $tools = [
        \App\Mcp\Tools\Dev\GetLaravelLogsTool::class,
        \App\Mcp\Tools\Dev\GetRouteListTool::class,
        \App\Mcp\Tools\Dev\GetMigrationStatusTool::class,
        \App\Mcp\Tools\Dev\RunArtisanCommandTool::class,
        \App\Mcp\Tools\Dev\GetModelSchemaTool::class,
        \App\Mcp\Tools\Dev\GetControllerActionsTool::class,
        \App\Mcp\Tools\Dev\GetVueComponentTreeTool::class,
        \App\Mcp\Tools\Dev\GetViteBuildStatusTool::class,
        \App\Mcp\Tools\Dev\SearchCodeTool::class,
        \App\Mcp\Tools\Dev\GetQueueStatusTool::class,
        \App\Mcp\Tools\Dev\GetDbTableInfoTool::class,
        \App\Mcp\Tools\Dev\GetPrimevueAuditTool::class,
        \App\Mcp\Tools\Dev\CompareV1V2Tool::class,
    ];
}
