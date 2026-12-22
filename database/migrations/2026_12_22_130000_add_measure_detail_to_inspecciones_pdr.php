<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inspecciones_preventivas_pdr', function (Blueprint $table) {
            $table->json('detalle_medidas')->nullable();
            $table->boolean('acompanada')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('inspecciones_preventivas_pdr', function (Blueprint $table) {
            $table->dropColumn(['detalle_medidas', 'acompanada']);
        });
    }
};
