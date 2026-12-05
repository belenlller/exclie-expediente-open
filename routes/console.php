<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Scheduler (requiere el cron /etc/cron.d/exclie-scheduler en prod)
|--------------------------------------------------------------------------
| ⚠️ app/Console/Kernel.php NO se usa en este skeleton (bootstrap/app.php);
| todo comando programado se registra AQUÍ o no corre nunca.
*/

Schedule::command('exclie:demo:reset --commit')
    ->dailyAt('08:00')
    ->timezone(config('demo.timezone'))
    ->withoutOverlapping()
    ->onOneServer()
    ->runInBackground();

// Sandboxes demo efímeros: barrer los vencidos cada 10 minutos para que nada
// de lo que hizo el visitante persista (plan demo 2026-07-29).
Schedule::command('exclie:demo:cleanup')
    ->everyTenMinutes()
    ->withoutOverlapping()
    ->onOneServer()
    ->runInBackground();

// Bitácora (NOM-024 6.6.1, 29-nov-2026): sellar cada minuto lo pendiente de la cadena de huellas y verificarla cada
// día; la verificación deja en laravel.log el último número y huella de cada cadena (ancla para comparar).
Schedule::command('exclie:bitacora:sellar')
    ->everyMinute()
    ->withoutOverlapping()
    ->onOneServer()
    ->runInBackground();

Schedule::command('exclie:bitacora:verificar')
    ->dailyAt('03:40')
    ->timezone(config('demo.timezone'))
    ->withoutOverlapping()
    ->onOneServer()
    ->runInBackground();

// Respaldos de expediente: barrer paquetes vencidos o ya descargados para que los ZIP
// no se acumulen en el disco (data-export, 2026-08-19).
Schedule::command('data-export:purge')
    ->hourly()
    ->withoutOverlapping()
    ->onOneServer()
    ->runInBackground();

// «Mi copia» del médico (2026-11-28): borra los paquetes caducados (el enlace vive 24 h), las copias atoradas y las
// carpetas sin copia viva. Deja la bitácora (copia_completa.caducada).
Schedule::command('exclie:copia-completa:purgar')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->onOneServer()
    ->runInBackground();

// Agenda (2026-10-02): recordatorio por correo ~24 h antes de cada cita. Cada hora;
// la acción respeta el horario hábil de cada organización (08:00–21:00) y es idempotente.
Schedule::command('exclie:appointments:send-reminders')
    ->hourlyAt(5)
    ->withoutOverlapping()
    ->onOneServer()
    ->runInBackground();

// Agenda: citas abiertas con más de 1 día → finished (con consulta/llegada) o no_show.
// Solo citas nativas v2 (excluye legacy). No envía mensajes. 07:15 UTC ≈ 01:15 Chihuahua.
Schedule::command('exclie:appointments:close-stale')
    ->dailyAt('07:15')
    ->withoutOverlapping()
    ->onOneServer()
    ->runInBackground();

// e.firma (Cumplimiento 2026): re-chequeo OCSP del SAT de los certificados en custodia + avisos de vencimiento.
// 14:30 UTC ≈ 08:30 Chihuahua: el aviso llega al empezar la jornada. Idempotente.
Schedule::command('exclie:efirma:recheck')
    ->dailyAt('14:30')
    ->withoutOverlapping()
    ->onOneServer()
    ->runInBackground();

// NOM-151: rezago y reintentos de constancias del PSC (no hace nada mientras no haya PSC configurado).
Schedule::command('exclie:nom151:stamp')
    ->hourly()
    ->withoutOverlapping()
    ->onOneServer()
    ->runInBackground();
