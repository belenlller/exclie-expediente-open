<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bitácora de exportaciones.
 *
 * Se escribe ANTES de generar nada: si el proceso falla a la mitad, igual queda constancia
 * de que se solicitó. Es requisito de trazabilidad (LFPDPPP 2025) y es lo que distingue una
 * entrega legítima de una extracción silenciosa.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('data_exports', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();          // identificador público, no el id interno

            // Titular que la solicitó. Sin FK dura: cada app define su tabla de usuarios.
            $table->unsignedBigInteger('owner_id');
            $table->string('owner_type');
            $table->index(['owner_type', 'owner_id']);

            $table->string('status', 20)->index();   // ExportStatus
            $table->string('profile');               // clase del ExportProfile usado
            $table->string('label');                 // lo que dice el perfil, legible

            // Consentimiento: qué aceptó y cuándo. Protege al titular y al proveedor.
            $table->timestamp('consented_at')->nullable();
            $table->string('consent_version', 20)->nullable();

            // Progreso — permite barra real sin consultar la cola
            $table->unsignedInteger('sections_total')->default(0);
            $table->unsignedInteger('sections_done')->default(0);
            $table->unsignedBigInteger('records_total')->default(0);
            $table->unsignedBigInteger('files_total')->default(0);
            $table->unsignedBigInteger('bytes_total')->default(0);

            // Entrega
            $table->string('disk')->nullable();
            $table->string('path')->nullable();
            $table->string('download_token', 64)->nullable()->unique();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamp('downloaded_at')->nullable();
            $table->string('downloaded_ip', 45)->nullable();
            $table->timestamp('purged_at')->nullable();

            $table->text('error')->nullable();

            // Trazabilidad de quién pidió, desde dónde
            $table->string('requested_ip', 45)->nullable();
            $table->text('user_agent')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('data_exports');
    }
};
