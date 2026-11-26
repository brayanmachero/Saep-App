<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pdr_activity_records', function (Blueprint $t) {
            $t->id();
            $t->string('form_id', 32);
            $t->string('record_id', 32);
            $t->unique(['form_id', 'record_id']);
            $t->date('fecha')->nullable()->index();
            $t->date('periodo')->nullable()->index();
            $t->timestamp('submitted_at')->nullable();
            $t->string('centro', 250);
            $t->string('persona', 250);
            $t->string('tema', 500);
            $t->string('mes_declarado', 250)->nullable();
            $t->timestamp('synced_at')->nullable();
            $t->timestamps();
        });
        Schema::create('pdr_cphs_requirements', function (Blueprint $t) {
            $t->id();
            $t->string('centro', 250);
            $t->date('desde');
            $t->date('hasta')->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
            $t->index(['centro', 'desde']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pdr_cphs_requirements');
        Schema::dropIfExists('pdr_activity_records');
    }
};
