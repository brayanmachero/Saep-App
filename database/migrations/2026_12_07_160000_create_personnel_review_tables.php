<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kizeo_personnel_snapshots', function (Blueprint $t) {
            $t->string('list_id')->primary();
            $t->json('definition')->nullable();
            $t->longText('items')->nullable();
            $t->timestamp('fetched_at')->nullable();
            $t->timestamp('attempted_at')->nullable();
            $t->text('last_error')->nullable();
        });
        Schema::create('talana_kizeo_sync_runs', function (Blueprint $t) {
            $t->id();
            $t->string('list_id');
            $t->string('status');
            $t->timestamp('started_at');
            $t->timestamp('finished_at')->nullable();
            $t->json('summary')->nullable();
            $t->text('error')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('talana_kizeo_sync_runs');
        Schema::dropIfExists('kizeo_personnel_snapshots');
    }
};
