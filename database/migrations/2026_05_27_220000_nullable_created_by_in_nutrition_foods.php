<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // SQL direct: keeping the existing FK to users.id but allowing NULL.
        // doctrine/dbal not required this way.
        DB::statement('ALTER TABLE nutrition_foods MODIFY created_by_user_id BIGINT UNSIGNED NULL');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE nutrition_foods MODIFY created_by_user_id BIGINT UNSIGNED NOT NULL');
    }
};
