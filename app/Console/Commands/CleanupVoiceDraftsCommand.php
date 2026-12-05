<?php

namespace App\Console\Commands;

use App\Models\Consultation;
use Illuminate\Console\Command;

class CleanupVoiceDraftsCommand extends Command
{
    protected $signature = 'voice:cleanup-drafts {--minutes=60 : Min age in minutes} {--dry-run}';

    protected $description = 'Soft-deletes consultations created as voice drafts that never received any clinical data';

    public function handle(): int
    {
        $minMinutes = (int) $this->option('minutes');
        $cutoff = now()->subMinutes($minMinutes);
        $dryRun = (bool) $this->option('dry-run');

        $query = Consultation::query()
            ->where('created_at', '<', $cutoff)
            ->whereNull('reason')
            ->whereNull('subjective')
            ->whereNull('objective')
            ->whereNull('assessment')
            ->whereNull('plan')
            ->whereNull('weight_kg')
            ->whereNull('bp_systolic')
            ->whereNull('temperature_c')
            ->whereDoesntHave('diagnoses')
            ->whereDoesntHave('prescriptions');

        $count = $query->count();
        $this->info("Encontrados {$count} drafts vacíos (más viejos que {$minMinutes} min)");

        if ($count === 0) {
            return self::SUCCESS;
        }

        if ($dryRun) {
            $this->warn('Dry run — no se eliminó nada');
            $query->limit(10)->get(['id', 'patient_id', 'created_at'])->each(function ($c) {
                $this->line("  - id={$c->id} patient_id={$c->patient_id} created_at={$c->created_at}");
            });
            return self::SUCCESS;
        }

        $deleted = $query->delete();
        $this->info("Soft-deleted {$deleted} drafts vacíos");

        return self::SUCCESS;
    }
}
