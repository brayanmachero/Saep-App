<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('descarga_contenedor_tarifas', function (Blueprint $table) {
            $table->string('unidad_cobro', 10)->nullable();
            $table->string('unidad_pago', 10)->nullable();
        });
        Schema::table('descarga_contenedores', function (Blueprint $table) {
            $table->string('unidad_cobro_snapshot', 10)->nullable();
            $table->string('unidad_pago_snapshot', 10)->nullable();
            $table->decimal('pago_unitario_snapshot', 14, 2)->nullable();
            $table->decimal('cobro_total_snapshot', 18, 2)->nullable();
            $table->string('turno', 40)->nullable();
            $table->text('observacion_interna')->nullable();
            $table->text('observacion_cliente')->nullable();
            $table->boolean('feriado')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('descarga_contenedores', fn (Blueprint $t) => $t->dropColumn([
            'unidad_cobro_snapshot', 'unidad_pago_snapshot', 'pago_unitario_snapshot',
            'cobro_total_snapshot', 'turno', 'observacion_interna', 'observacion_cliente', 'feriado',
        ]));
        Schema::table('descarga_contenedor_tarifas', fn (Blueprint $t) => $t->dropColumn(['unidad_cobro', 'unidad_pago']));
    }
};
