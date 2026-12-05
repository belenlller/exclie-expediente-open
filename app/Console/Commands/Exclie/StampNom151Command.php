<?php

namespace App\Console\Commands\Exclie;

use App\Domain\Signing\Services\ComplianceRollout;
use App\Domain\Signing\Services\Nom151Stamper;
use App\Jobs\StampIssuedDocumentNom151Job;
use App\Models\IssuedDocument;
use Illuminate\Console\Command;

class StampNom151Command extends Command
{
    protected $signature = 'exclie:nom151:stamp {--limit=200 : Máximo de documentos por corrida}';

    protected $description = 'Encola la constancia NOM-151 (PSC) de los documentos emitidos que aún no la tienen o cuyo intento falló.';

    public function handle(Nom151Stamper $stamper): int
    {
        if (! $stamper->enabled()) {
            $this->info('NOM-151: sin PSC configurado (NOM151_DRIVER/NOM151_TSA_URL); nada que hacer.');

            return self::SUCCESS;
        }

        $ids = IssuedDocument::where(fn ($q) => $q->whereNull('nom151_status')->orWhere('nom151_status', Nom151Stamper::FAILED))
            ->with('issuer')->orderBy('id')->limit((int) $this->option('limit'))->get()
            // En demostración solo se sellan documentos de usuarios con Cumplimiento 2026 (médicos nuevos y Super Admin).
            ->filter(fn (IssuedDocument $d) => ! $stamper->isDemo() || ComplianceRollout::enabledFor($d->issuer))
            ->pluck('id');
        IssuedDocument::whereIn('id', $ids)->update(['nom151_status' => Nom151Stamper::PENDING]);
        $ids->each(fn (int $id) => StampIssuedDocumentNom151Job::dispatch($id));
        $this->info("NOM-151: {$ids->count()} documentos encolados.");

        return self::SUCCESS;
    }
}
