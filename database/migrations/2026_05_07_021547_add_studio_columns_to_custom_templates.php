<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('custom_templates', function (Blueprint $table) {
            $table->json('schema_json')->nullable()->after('admin_notes');
            $table->json('meta_json')->nullable()->after('schema_json');
            $table->string('model_snapshot', 100)->nullable()->after('meta_json');
            $table->unsignedBigInteger('tokens_consumed')->default(0)->after('model_snapshot');
            $table->decimal('credits_charged', 10, 2)->default(0)->after('tokens_consumed');
            $table->string('schema_version', 20)->nullable()->after('credits_charged');
            $table->uuid('studio_session_id')->nullable()->after('schema_version')->index();
        });
    }

    public function down(): void
    {
        Schema::table('custom_templates', function (Blueprint $table) {
            $table->dropColumn([
                'schema_json',
                'meta_json',
                'model_snapshot',
                'tokens_consumed',
                'credits_charged',
                'schema_version',
                'studio_session_id',
            ]);
        });
    }
};
