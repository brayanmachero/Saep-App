<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kizeo_archive_checks', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('requested_by')->nullable();
            $t->date('from_date');
            $t->date('to_date');
            $t->string('status')->default('queued');
            $t->timestamp('started_at')->nullable();
            $t->timestamp('finished_at')->nullable();
            $t->unsignedInteger('total')->default(0);
            $t->unsignedInteger('verified')->default(0);
            $t->unsignedInteger('missing')->default(0);
            $t->unsignedInteger('unverified')->default(0);
            $t->text('error')->nullable();
            $t->timestamps();
        });
        Schema::create('kizeo_archive_check_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('check_id')->constrained('kizeo_archive_checks')->cascadeOnDelete();
            $t->string('form_id', 80);
            $t->string('data_id', 80);
            $t->string('category', 30);
            $t->string('form_name', 180);
            $t->string('center', 180)->nullable();
            $t->date('activity_date')->nullable();
            $t->timestamp('source_created_at')->nullable();
            $t->string('status', 30);
            $t->text('sharepoint_path')->nullable();
            $t->string('file_item_id')->nullable();
            $t->unsignedBigInteger('size')->nullable();
            $t->text('web_url')->nullable();
            $t->text('error')->nullable();
            $t->json('metadata')->nullable();
            $t->timestamp('checked_at')->nullable();
            $t->unique(['check_id', 'form_id', 'data_id']);
            $t->index(['check_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kizeo_archive_check_items');
        Schema::dropIfExists('kizeo_archive_checks');
    }
};
