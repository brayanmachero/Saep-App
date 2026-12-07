<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('personnel_selection_batches', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->unsignedBigInteger('requested_by');
            $t->string('list_id');
            $t->string('status');
            $t->json('requested_ruts');
            $t->json('results')->nullable();
            $t->timestamp('started_at')->nullable();
            $t->timestamp('finished_at')->nullable();
            $t->text('error')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('personnel_selection_batches');
    }
};
