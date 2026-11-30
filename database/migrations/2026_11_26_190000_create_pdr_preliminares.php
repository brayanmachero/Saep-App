<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pdr_preliminares', function (Blueprint $t) {
            $t->id();
            $t->string('record_id', 60)->unique();
            $t->date('fecha')->nullable()->index();
            foreach (['centro', 'reportante', 'tipo', 'lugar', 'maquina', 'contacto', 'cuerpo', 'lesion', 'causa', 'edad', 'antiguedad', 'edad_tramo', 'antiguedad_tramo'] as $field) {
                $t->string($field, 500);
            }
            $t->timestamp('synced_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pdr_preliminares');
    }
};
