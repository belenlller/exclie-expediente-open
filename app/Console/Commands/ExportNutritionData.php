<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ExportNutritionData extends Command
{
    protected $signature = 'nutrition:export {--file=nutrition_data.sql}';
    protected $description = 'Export all nutrition tables to SQL file';

    private $tables = [
        'nutrition_foods',
        'nutrition_food_portions',
        'nutrition_recipes',
        'nutrition_recipe_items',
        'nutrition_plans',
        'nutrition_plan_days',
        'nutrition_plan_meals',
        'nutrition_plan_items',
        'nutrition_templates',
        'nutrition_template_days',
        'nutrition_template_meals',
        'nutrition_template_meal_items',
    ];

    public function handle()
    {
        $filename = $this->option('file');
        $filepath = base_path($filename);

        $this->info("🚀 Starting export of nutrition tables...");
        $this->newLine();

        $sql = [];

        // Header
        $sql[] = "-- Exclie Nutrition Data Export";
        $sql[] = "-- Generated: " . now()->toDateTimeString();
        $sql[] = "-- Database: " . config('database.connections.mysql.database');
        $sql[] = "";
        $sql[] = "SET FOREIGN_KEY_CHECKS=0;";
        $sql[] = "SET SQL_MODE = \"NO_AUTO_VALUE_ON_ZERO\";";
        $sql[] = "START TRANSACTION;";
        $sql[] = "SET time_zone = \"+00:00\";";
        $sql[] = "";

        // Export each table
        foreach ($this->tables as $table) {
            $this->info("📦 Exporting {$table}...");

            // Check if table exists
            if (!DB::getSchemaBuilder()->hasTable($table)) {
                $this->warn("   ⚠️  Table {$table} does not exist, skipping...");
                continue;
            }

            $count = DB::table($table)->count();

            if ($count === 0) {
                $this->comment("   ℹ️  Table {$table} is empty, skipping data...");
                continue;
            }

            $sql[] = "-- --------------------------------------------------------";
            $sql[] = "-- Table: {$table} ({$count} rows)";
            $sql[] = "-- --------------------------------------------------------";
            $sql[] = "";

            // Truncate table first
            $sql[] = "TRUNCATE TABLE `{$table}`;";
            $sql[] = "";

            // Get all records
            $records = DB::table($table)->get();

            if ($records->isEmpty()) {
                continue;
            }

            // Generate INSERT statements (batch insert for better performance)
            $columns = array_keys((array) $records->first());
            $columnsList = '`' . implode('`, `', $columns) . '`';

            $sql[] = "INSERT INTO `{$table}` ({$columnsList}) VALUES";

            $values = [];
            foreach ($records as $record) {
                $row = (array) $record;
                $escapedValues = array_map(function($value) {
                    if (is_null($value)) {
                        return 'NULL';
                    }
                    if (is_numeric($value)) {
                        return $value;
                    }
                    return "'" . addslashes($value) . "'";
                }, $row);

                $values[] = "(" . implode(', ', $escapedValues) . ")";
            }

            $sql[] = implode(",\n", $values) . ";";
            $sql[] = "";

            $this->info("   ✅ Exported {$count} rows from {$table}");
        }

        // Footer
        $sql[] = "";
        $sql[] = "SET FOREIGN_KEY_CHECKS=1;";
        $sql[] = "COMMIT;";
        $sql[] = "";
        $sql[] = "-- Export completed: " . now()->toDateTimeString();

        // Write to file
        file_put_contents($filepath, implode("\n", $sql));

        $this->newLine();
        $this->info("✅ Export completed successfully!");
        $this->info("📄 File: {$filepath}");
        $this->info("📊 Size: " . $this->formatBytes(filesize($filepath)));
        $this->newLine();

        // Show summary
        $this->table(
            ['Table', 'Rows'],
            collect($this->tables)->map(function($table) {
                if (!DB::getSchemaBuilder()->hasTable($table)) {
                    return [$table, 'N/A'];
                }
                $count = DB::table($table)->count();
                return [$table, number_format($count)];
            })
        );

        return 0;
    }

    private function formatBytes($bytes, $precision = 2)
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);
        $bytes /= pow(1024, $pow);

        return round($bytes, $precision) . ' ' . $units[$pow];
    }
}
