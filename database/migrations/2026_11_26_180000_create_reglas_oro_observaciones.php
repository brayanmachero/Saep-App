<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reglas_oro_observaciones', function (Blueprint $table) {
            $table->id();
            $table->string('form_id', 30);
            $table->string('record_id', 60);
            $table->date('fecha')->nullable()->index();
            $table->string('centro')->index();
            $table->string('observador')->index();
            $table->string('trabajador');
            $table->json('respuestas');
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
            $table->unique(['form_id', 'record_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reglas_oro_observaciones');
    }
};
