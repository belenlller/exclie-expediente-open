<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE consultation_prescriptions
            MODIFY dosage VARCHAR(500) NULL,
            MODIFY frequency VARCHAR(500) NULL,
            MODIFY duration VARCHAR(500) NULL,
            MODIFY route VARCHAR(500) NULL,
            MODIFY presentation VARCHAR(500) NULL');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE consultation_prescriptions
            MODIFY dosage VARCHAR(100) NULL,
            MODIFY frequency VARCHAR(100) NULL,
            MODIFY duration VARCHAR(100) NULL,
            MODIFY route VARCHAR(100) NULL,
            MODIFY presentation VARCHAR(100) NULL');
    }
};
