<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Addendums de consulta (NOM-004 5.10): nota complementaria con su propia
     * fecha, hora y autor, que NUNCA modifica la consulta original. Es el único
     * mecanismo de corrección una vez vencida la ventana de edición.
     * Sin deletes: un addendum no se borra ni se edita.
     */
    public function up(): void
    {
        Schema::create('consultation_addendums', function (Blueprint $table) {
            $table->id();
            $table->foreignId('consultation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('content');
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consultation_addendums');
    }
};
