<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Esquema de vacunación del PACIENTE (app + web), multi-país.
     * - vaccine_schedule_items: catálogo oficial por país (cartilla MX, CDC US,
     *   Canadá, KDCA KR, MHLW JP) + COVID transversal. Solo lectura.
     * - patient_vaccines: dosis que el paciente REGISTRA (capa reportada); el
     *   médico las valida (validated_*). No es el registro clínico legal.
     */
    public function up(): void
    {
        Schema::create('vaccine_schedule_items', function (Blueprint $table) {
            $table->id();
            $table->char('country', 2);          // MX, US, CA, KR, JP, INTL (COVID/viajero)
            $table->string('code', 40);           // BCG, HEPB, COVID19...
            $table->string('name');               // localizado por 'lang'
            $table->char('lang', 2)->default('es');
            $table->string('disease')->nullable(); // qué previene
            $table->string('recommended_age')->nullable(); // "Al nacer", "2 meses"...
            $table->unsignedSmallInteger('doses')->default(1);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_covid')->default(false);
            $table->timestamps();

            $table->index(['country', 'lang']);
        });

        Schema::create('patient_vaccines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('schedule_item_id')->nullable()->constrained('vaccine_schedule_items')->nullOnDelete();
            $table->string('vaccine_name');       // del catálogo o libre
            $table->string('dose_label')->nullable(); // "1ª dosis", "Refuerzo"
            $table->date('applied_on')->nullable();
            $table->string('manufacturer')->nullable();
            $table->string('lot_number')->nullable();
            $table->boolean('is_covid')->default(false);
            $table->string('country', 2)->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('validated_at')->nullable();
            $table->foreignId('validated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['patient_id', 'applied_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_vaccines');
        Schema::dropIfExists('vaccine_schedule_items');
    }
};
