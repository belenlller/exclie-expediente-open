<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Bitácora de LECTURAS de expediente (NOM-004-SSA3-2012): quién abrió qué
     * expediente, cuándo y desde qué IP. Complementa a `patient_access_logs`,
     * que audita CAMBIOS de acceso (grants/revokes), no lecturas.
     */
    public function up(): void
    {
        Schema::create('patient_record_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('organization_id')->nullable();
            $table->string('action', 50); // view_expediente, view_consultation, download_file, portal_view…
            $table->string('route', 100)->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['patient_id', 'created_at'], 'prv_patient_date_idx');
            $table->index(['user_id', 'created_at'], 'prv_user_date_idx');
            $table->index('organization_id', 'prv_org_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_record_views');
    }
};
