<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * patient_procedures — procedimientos quirúrgicos/intervenciones documentados a nivel
 * paciente (sin atarse a una consulta específica). Reemplaza el camino actual de
 * mapearlos como antecedentes QUIRURGICO. Origen legacy: admin_exclie.procedimientos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patient_procedures', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->bigIncrements('id');
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->foreignId('consultation_id')->nullable()
                ->constrained('consultations')->nullOnDelete()
                ->comment('Opcional: consulta donde se documentó');

            $table->string('name', 191)->comment('Nombre del procedimiento');
            $table->text('description')->nullable();
            $table->date('performed_at')->nullable();
            $table->string('hospital', 191)->nullable();
            $table->string('surgeon', 191)->nullable();
            $table->text('notes')->nullable();

            $table->bigInteger('legacy_id')->unsigned()->nullable()->unique();

            $table->foreignId('created_by_user_id')->nullable()
                ->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['organization_id', 'patient_id'], 'idx_proc_org_patient');
            $table->index(['patient_id', 'performed_at'], 'idx_proc_patient_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_procedures');
    }
};
