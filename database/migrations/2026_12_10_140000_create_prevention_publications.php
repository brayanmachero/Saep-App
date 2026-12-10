<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prevention_categories', function (Blueprint $t) {
            $t->id();
            $t->string('name', 100);
            $t->string('slug', 140)->unique();
            $t->string('description', 250)->nullable();
            $t->string('icon', 40)->default('shield-check');
            $t->string('color', 7)->default('#227d83');
            $t->unsignedSmallInteger('position')->default(10);
            $t->boolean('enabled')->default(true);
            $t->timestamps();
        });
        Schema::create('prevention_posts', function (Blueprint $t) {
            $t->id();
            $t->string('slug', 240)->unique();
            $t->foreignId('category_id')->constrained('prevention_categories');
            $t->string('title', 180);
            $t->string('excerpt', 320)->nullable();
            $t->mediumText('body')->nullable();
            $t->string('kind', 20)->default('news');
            $t->string('status', 20)->default('draft');
            $t->boolean('pinned')->default(false);
            $t->string('video_url', 600)->nullable();
            $t->unsignedBigInteger('created_by');
            $t->unsignedBigInteger('updated_by');
            $t->unsignedInteger('version')->default(1);
            $t->timestamp('published_at')->nullable();
            $t->timestamps();
            $t->softDeletes();
            $t->index(['status', 'published_at']);
            $t->index(['category_id', 'status']);
        });
        Schema::create('prevention_media', function (Blueprint $t) {
            $t->ulid('id')->primary();
            $t->foreignId('post_id')->constrained('prevention_posts')->cascadeOnDelete();
            $t->string('path', 500);
            $t->string('name', 220);
            $t->string('mime', 100);
            $t->string('kind', 20);
            $t->unsignedBigInteger('size');
            $t->boolean('is_cover')->default(false);
            $t->unsignedSmallInteger('position')->default(0);
            $t->timestamps();
        });
        Schema::create('prevention_likes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('post_id')->constrained('prevention_posts')->cascadeOnDelete();
            $t->char('visitor_hash', 64);
            $t->timestamps();
            $t->unique(['post_id', 'visitor_hash']);
        });
        Schema::create('prevention_post_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('post_id')->constrained('prevention_posts')->cascadeOnDelete();
            $t->unsignedBigInteger('actor_id');
            $t->string('action', 30);
            $t->json('details')->nullable();
            $t->timestamps();
        });
        foreach ([
            ['Noticias', 'noticias', 'Actualidad del equipo de prevención.', 'newspaper', '#227d83'],
            ['Charlas y capacitación', 'charlas-capacitacion', 'Material para aprender y compartir.', 'mortarboard', '#5b59ad'],
            ['Campañas', 'campanas', 'Iniciativas y actividades preventivas.', 'megaphone', '#cd682d'],
            ['Protocolos y procedimientos', 'protocolos', 'Documentos y orientaciones de trabajo.', 'journal-check', '#3769aa'],
            ['Alertas de seguridad', 'alertas', 'Comunicados y avisos destacados.', 'exclamation-triangle', '#b95645'],
            ['Comité Paritario', 'comite-paritario', 'Información y actividades del CPHS.', 'people', '#367959'],
            ['Bienestar y autocuidado', 'bienestar', 'Contenidos para nuestra comunidad.', 'heart-pulse', '#a84d79'],
        ] as $i => $c) {
            DB::table('prevention_categories')->insert(['name' => $c[0], 'slug' => $c[1], 'description' => $c[2], 'icon' => $c[3], 'color' => $c[4], 'position' => ($i + 1) * 10, 'enabled' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
        if (Schema::hasTable('modulos')) {
            DB::table('modulos')->insertOrIgnore(['slug' => 'publicaciones_prevencion', 'nombre' => 'Publicaciones Prevención', 'descripcion' => 'Gestión del muro público de Prevención SAEP.', 'icono' => 'bi-newspaper', 'grupo' => 'Prevención SST', 'orden' => 35, 'activo' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        foreach (['prevention_post_events', 'prevention_likes', 'prevention_media', 'prevention_posts', 'prevention_categories'] as $table) {
            Schema::dropIfExists($table);
        }
        if (Schema::hasTable('modulos')) {
            DB::table('modulos')->where('slug', 'publicaciones_prevencion')->delete();
        }
    }
};
