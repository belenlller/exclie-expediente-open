<?php

namespace Database\Seeders;

use App\Models\MedicalCatalog;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\ToModel;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithStartRow;
use Maatwebsite\Excel\Facades\Excel;

class MedicalCatalogsSeeder extends Seeder
{
    public function run(): void
    {
        $this->command->info('Starting Medical Catalogs import...');

        // Los catálogos CIE-10 y CIE-11 no vienen en el repositorio (sus licencias no permiten redistribuirlos aquí).
        // Cada instalación los descarga de su fuente oficial y los deja en database/data/ (ver README, «Catálogos de
        // diagnósticos»). Sin ningún archivo no se toca la tabla: así un seed sin catálogos no borra los ya cargados.
        $cie10Path = database_path('data/cie10.xlsx');
        $cie11Path = database_path('data/cie11.xlsx');
        if (! file_exists($cie10Path) && ! file_exists($cie11Path)) {
            $this->command->warn('Catálogos CIE no encontrados en database/data/ (cie10.xlsx, cie11.xlsx): se omite la carga. '
                .'Descárguelos de su fuente oficial; el README explica de dónde y cómo.');

            return;
        }

        // Clear existing catalogs (disable foreign key checks temporarily)
        $this->command->info('Clearing medical_catalogs table...');
        DB::statement('SET FOREIGN_KEY_CHECKS=0;');
        MedicalCatalog::truncate();
        DB::statement('SET FOREIGN_KEY_CHECKS=1;');

        // Import CIE-10
        if (file_exists($cie10Path)) {
            $this->command->info('Importing CIE-10 catalog...');
            Excel::import(new CIE10Import, $cie10Path);
            $this->command->info('CIE-10 imported successfully!');
        } else {
            $this->command->warn("CIE-10 no encontrado en {$cie10Path}: se omite (ver README).");
        }

        // Import CIE-11
        if (file_exists($cie11Path)) {
            $this->command->info('Importing CIE-11 catalog...');
            Excel::import(new CIE11Import, $cie11Path);
            $this->command->info('CIE-11 imported successfully!');
        } else {
            $this->command->warn("CIE-11 no encontrado en {$cie11Path}: se omite (ver README).");
        }

        $totalCie10 = MedicalCatalog::where('type', 'CIE10')->count();
        $totalCie11 = MedicalCatalog::where('type', 'CIE11')->count();

        $this->command->info('Import completed!');
        $this->command->info("Total CIE-10 entries: {$totalCie10}");
        $this->command->info("Total CIE-11 entries: {$totalCie11}");
    }
}

/**
 * CIE-10 Import Handler
 * Column C (index 2) = Code
 * Column E (index 4) = Description
 */
class CIE10Import implements ToModel, WithChunkReading, WithStartRow
{
    private int $rowCount = 0;

    public function startRow(): int
    {
        return 2; // Skip header row
    }

    public function model(array $row)
    {
        $this->rowCount++;

        // Column C = Code (index 2), Column E = Description (index 4)
        $code = isset($row[2]) ? trim($row[2]) : '';
        $description = isset($row[4]) ? trim($row[4]) : '';

        // Only skip if code is completely empty
        if (empty($code)) {
            return null;
        }

        // Use description as-is (no cleaning, no modification)
        // If description is empty, skip
        if (empty($description)) {
            return null;
        }

        // Log progress every 1000 rows
        if ($this->rowCount % 1000 === 0) {
            echo "Processed {$this->rowCount} CIE-10 rows...\n";
        }

        return new MedicalCatalog([
            'code' => $code,
            'description' => $description,
            'type' => 'CIE10',
            'organization_id' => null, // Official catalog
        ]);
    }

    public function chunkSize(): int
    {
        return 1000;
    }
}

/**
 * CIE-11 Import Handler
 * CORRECTED BASED ON EXCEL INSPECTION:
 * Column C (index 2) = Code (e.g., 8A80, BlockL1-8A8)
 * Column F (index 5) = Description (e.g., "- - Migraña")
 */
class CIE11Import implements ToModel, WithChunkReading, WithStartRow
{
    private int $rowCount = 0;

    public function startRow(): int
    {
        return 2; // Skip header row
    }

    public function model(array $row)
    {
        $this->rowCount++;

        // Column C = Code (index 2), Column F = Description (index 5)
        $code = isset($row[2]) ? trim($row[2]) : '';
        $description = isset($row[5]) ? trim($row[5]) : '';

        // ONLY skip if code is completely empty
        // Import everything else (including BlockL1, BlockL2, etc.)
        if (empty($code)) {
            return null;
        }

        // Use description as-is (NO cleaning, NO modification)
        // Preserve original formatting including dashes
        if (empty($description)) {
            return null;
        }

        // Log progress every 1000 rows
        if ($this->rowCount % 1000 === 0) {
            echo "Processed {$this->rowCount} CIE-11 rows...\n";
        }

        return new MedicalCatalog([
            'code' => $code,
            'description' => $description,
            'type' => 'CIE11',
            'organization_id' => null, // Official catalog
        ]);
    }

    public function chunkSize(): int
    {
        return 1000;
    }
}
