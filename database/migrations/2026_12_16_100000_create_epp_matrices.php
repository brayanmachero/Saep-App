<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('epp_matrices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('centro_id');
            $table->unsignedBigInteger('usuario_id');
            $table->string('autor');
            $table->string('accion', 20);
            $table->json('variantes');
            $table->string('motivo', 500);
            $table->timestamp('created_at');
            $table->index(['centro_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('epp_matrices');
    }
};
