<?php

namespace App\Console\Commands;

use App\Models\MxMunicipality;
use App\Models\MxPostalCode;
use App\Models\MxState;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ImportPostalCodesCommand extends Command
{
    protected $signature = 'mx:import-postal-codes {csv_path : Path to a SEPOMEX/INEGI-like CSV file}';

    protected $description = 'Import Mexico postal codes/settlements from a CSV into mx_postal_codes (upsert).';

    public function handle(): int
    {
        $path = (string) $this->argument('csv_path');

        if (! is_file($path) || ! is_readable($path)) {
            $this->error('CSV file not found or not readable: '.$path);

            return self::FAILURE;
        }

        $file = new \SplFileObject($path);
        $file->setFlags(\SplFileObject::READ_CSV | \SplFileObject::SKIP_EMPTY | \SplFileObject::DROP_NEW_LINE);

        $header = null;
        $buffer = [];
        $count = 0;

        foreach ($file as $row) {
            if (! is_array($row) || $row === [null]) {
                continue;
            }

            if ($header === null) {
                $header = array_map(fn ($h) => strtolower(trim((string) $h)), $row);

                continue;
            }

            $data = $this->mapRow($header, $row);
            if (! $data) {
                continue;
            }

            $buffer[] = $data;
            $count++;

            if (count($buffer) >= 1000) {
                $this->flush($buffer);
                $buffer = [];
                $this->info('Imported rows: '.$count);
            }
        }

        if ($buffer) {
            $this->flush($buffer);
        }

        $this->info('Done. Total processed rows: '.$count);

        return self::SUCCESS;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function mapRow(array $header, array $row): ?array
    {
        $row = array_map(fn ($v) => trim((string) $v), $row);
        $assoc = [];
        foreach ($header as $i => $key) {
            $assoc[$key] = $row[$i] ?? null;
        }

        // Support common SEPOMEX header aliases.
        $postalCode = $assoc['postal_code'] ?? $assoc['d_codigo'] ?? null;
        $settlement = $assoc['settlement'] ?? $assoc['d_asenta'] ?? null;
        $settlementType = $assoc['settlement_type'] ?? $assoc['d_tipo_asenta'] ?? null;
        $city = $assoc['city'] ?? $assoc['d_ciudad'] ?? null;
        $zoneType = $assoc['zone_type'] ?? $assoc['d_zona'] ?? null;

        $stateInegi = $assoc['state_inegi_code'] ?? $assoc['c_estado'] ?? null;
        $stateName = $assoc['state_name'] ?? $assoc['d_estado'] ?? null;
        $stateCurp = $assoc['curp_code'] ?? null;

        $munInegi = $assoc['municipality_inegi_code'] ?? $assoc['c_mnpio'] ?? null;
        $munName = $assoc['municipality_name'] ?? $assoc['d_mnpio'] ?? null;

        if (! $postalCode || ! $settlement) {
            return null;
        }

        $postalCode = str_pad(preg_replace('/\D/', '', (string) $postalCode) ?? '', 5, '0', STR_PAD_LEFT);
        if (strlen($postalCode) !== 5) {
            return null;
        }

        $state = null;
        if ($stateInegi) {
            $state = MxState::query()->where('inegi_code', str_pad((string) $stateInegi, 2, '0', STR_PAD_LEFT))->first();
        }
        if (! $state && $stateCurp) {
            $state = MxState::query()->where('curp_code', strtoupper((string) $stateCurp))->first();
        }
        if (! $state && $stateName) {
            $state = MxState::query()->where('name', $stateName)->first();
        }
        if (! $state) {
            // If states weren't seeded, we cannot safely import municipalities/CP.
            return null;
        }

        $municipality = null;
        if ($munInegi) {
            $municipality = MxMunicipality::query()
                ->where('state_id', $state->id)
                ->where('inegi_code', str_pad((string) $munInegi, 3, '0', STR_PAD_LEFT))
                ->first();
        }
        if (! $municipality && $munName) {
            $municipality = MxMunicipality::firstOrCreate(
                ['state_id' => $state->id, 'inegi_code' => str_pad((string) ($munInegi ?: '000'), 3, '0', STR_PAD_LEFT)],
                ['name' => $munName]
            );
        }
        if (! $municipality) {
            return null;
        }

        return [
            'postal_code' => $postalCode,
            'state_id' => $state->id,
            'municipality_id' => $municipality->id,
            'settlement' => $settlement,
            'settlement_type' => $settlementType ?: null,
            'city' => $city ?: null,
            'zone_type' => $zoneType ?: null,
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function flush(array $rows): void
    {
        DB::table((new MxPostalCode)->getTable())->upsert(
            $rows,
            ['postal_code', 'settlement', 'municipality_id'],
            ['state_id', 'settlement_type', 'city', 'zone_type', 'updated_at']
        );
    }
}
