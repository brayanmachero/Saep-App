<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('reservas_vehiculos', function (Blueprint $table) {
            $table->uuid('serie_uuid')->nullable()->index();
            $table->timestamp('retorno_recordado_at')->nullable();
        });
        Schema::table('reserva_vehiculo_eventos', function (Blueprint $table) {
            $table->string('aviso_estado', 16)->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('reserva_vehiculo_eventos', function (Blueprint $table) {
            $table->dropIndex(['aviso_estado']);
            $table->dropColumn('aviso_estado');
        });
        Schema::table('reservas_vehiculos', function (Blueprint $table) {
            $table->dropIndex(['serie_uuid']);
            $table->dropColumn(['serie_uuid', 'retorno_recordado_at']);
        });
    }
};
