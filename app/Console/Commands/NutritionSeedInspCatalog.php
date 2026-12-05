<?php

namespace App\Console\Commands;

use Database\Seeders\NutritionInspBaseSeeder;
use Illuminate\Console\Command;

class NutritionSeedInspCatalog extends Command
{
    protected $signature = 'nutrition:seed-base {--org= : Solo una organización (id). Si se omite, todas las orgs con diets_enabled.}';

    protected $description = 'Pobla el catálogo base INSP-equivalente (~150 alimentos mexicanos) en una o todas las organizaciones con Dietas activado. Idempotente: no duplica.';

    public function handle(): int
    {
        $orgId = $this->option('org') ? (int) $this->option('org') : null;

        $this->info($orgId
            ? "Poblando catálogo base para org #{$orgId}..."
            : 'Poblando catálogo base para todas las orgs con dietas_enabled...');

        $seeder = new NutritionInspBaseSeeder;
        $seeder->setCommand($this);
        $seeder->run($orgId);

        return self::SUCCESS;
    }
}
