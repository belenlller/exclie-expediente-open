<?php

namespace App\Mcp\Tools\Dev;

use App\Mcp\Concerns\AuditsToolUsage;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get-queue-status')]
#[Title('Get Queue Status')]
#[Description('Muestra el estado de las colas: jobs fallidos, conteo de jobs pendientes y detalles de los failed jobs.')]
#[IsReadOnly]
class GetQueueStatusTool extends Tool
{
    use AuditsToolUsage;

    public function schema(JsonSchema $schema): array
    {
        return [];
    }

    public function handle(Request $request): Response
    {
        $startTime = microtime(true);

        try {
            $output = "--- Estado de Colas ---\n\n";

            // Failed jobs count
            $failedCount = 0;
            try {
                $failedCount = DB::table('failed_jobs')->count();
                $output .= "Jobs fallidos: {$failedCount}\n";
            } catch (\Throwable) {
                $output .= "Jobs fallidos: (tabla failed_jobs no disponible)\n";
            }

            // Pending jobs count (if jobs table exists)
            try {
                $pendingCount = DB::table('jobs')->count();
                $output .= "Jobs pendientes: {$pendingCount}\n";

                // Group by queue
                $byQueue = DB::table('jobs')
                    ->select('queue', DB::raw('count(*) as total'))
                    ->groupBy('queue')
                    ->get();

                if ($byQueue->isNotEmpty()) {
                    $output .= "\nJobs por cola:\n";
                    foreach ($byQueue as $row) {
                        $output .= "  {$row->queue}: {$row->total}\n";
                    }
                }
            } catch (\Throwable) {
                $output .= "Jobs pendientes: (tabla jobs no disponible - puede estar usando Redis)\n";
            }

            // Failed jobs details
            if ($failedCount > 0) {
                $output .= "\n--- Detalles de Failed Jobs ---\n\n";

                Artisan::call('queue:failed', ['--no-ansi' => true]);
                $failedOutput = Artisan::output();
                $output .= $failedOutput;
            }

            // Queue driver info
            $driver = config('queue.default', 'sync');
            $output .= "\nDriver de cola: {$driver}\n";

            if ($driver === 'redis') {
                $connection = config('queue.connections.redis.connection', 'default');
                $queueName = config('queue.connections.redis.queue', 'default');
                $output .= "Conexión Redis: {$connection}\n";
                $output .= "Cola por defecto: {$queueName}\n";
            }

            $this->audit($request, 'dev', 'get-queue-status', [], true, null, $this->elapsed($startTime));

            return Response::text($output);
        } catch (\Throwable $e) {
            return $this->toolFailure($request, 'dev', 'get-queue-status', [], $e, $this->elapsed($startTime), "Error obteniendo estado de colas");
        }
    }

    private function elapsed(float $startTime): int
    {
        return (int) ((microtime(true) - $startTime) * 1000);
    }
}
