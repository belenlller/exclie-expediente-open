<?php

namespace App\Console\Commands;

use App\Models\Patient;
use Illuminate\Console\Command;

class MigratePatientHistory extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'clinical:migrate-history {--dry-run : Run without making changes}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Migrate existing patient_antecedents data to patients.medical_notes field';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $dryRun = $this->option('dry-run');

        if ($dryRun) {
            $this->info('🔍 DRY RUN MODE - No changes will be made');
            $this->newLine();
        }

        $this->info('Starting patient history migration...');
        $this->newLine();

        // Get all patients with antecedents
        $patients = Patient::whereHas('antecedents')->with('antecedents')->get();

        if ($patients->isEmpty()) {
            $this->warn('No patients with antecedents found.');

            return Command::SUCCESS;
        }

        $this->info("Found {$patients->count()} patients with antecedents");
        $this->newLine();

        $bar = $this->output->createProgressBar($patients->count());
        $bar->start();

        $updated = 0;
        $skipped = 0;

        foreach ($patients as $patient) {
            // Skip if patient already has medical_notes (don't overwrite)
            if (! empty($patient->medical_notes)) {
                $skipped++;
                $bar->advance();

                continue;
            }

            // Build medical notes from antecedents
            $medicalNotes = $this->buildMedicalNotes($patient->antecedents);

            if (! $dryRun && ! empty($medicalNotes)) {
                $patient->update(['medical_notes' => $medicalNotes]);
                $updated++;
            } elseif ($dryRun && ! empty($medicalNotes)) {
                $updated++; // Count what would be updated
            }

            $bar->advance();
        }

        $bar->finish();
        $this->newLine(2);

        // Summary
        $this->info('Migration completed!');
        $this->newLine();
        $this->table(
            ['Status', 'Count'],
            [
                ['Patients processed', $patients->count()],
                [$dryRun ? 'Would update' : 'Updated', $updated],
                ['Skipped (already has notes)', $skipped],
            ]
        );

        if ($dryRun) {
            $this->newLine();
            $this->comment('💡 Run without --dry-run to apply changes');
        }

        return Command::SUCCESS;
    }

    /**
     * Build medical notes text from patient antecedents
     */
    private function buildMedicalNotes($antecedents): string
    {
        if ($antecedents->isEmpty()) {
            return '';
        }

        $sections = [];

        // Group by antecedent type
        $grouped = $antecedents->groupBy('antecedent_type');

        $typeLabels = [
            'HEREDOFAMILIAR' => 'Antecedentes Heredofamiliares',
            'PATOLOGICO' => 'Antecedentes Patológicos',
            'NO_PATOLOGICO' => 'Antecedentes No Patológicos',
            'QUIRURGICO' => 'Antecedentes Quirúrgicos',
            'GINECOLOGICO' => 'Antecedentes Ginecológicos',
        ];

        foreach ($typeLabels as $type => $label) {
            if ($grouped->has($type)) {
                $items = $grouped[$type];
                $section = "=== {$label} ===\n";

                foreach ($items as $item) {
                    $section .= "• {$item->description}";

                    // Add date if available
                    if ($item->since_date) {
                        $section .= " (desde: {$item->since_date->format('Y-m-d')})";
                    } elseif ($item->since_text) {
                        $section .= " (desde: {$item->since_text})";
                    }

                    $section .= "\n";
                }

                $sections[] = $section;
            }
        }

        return implode("\n", $sections);
    }
}
