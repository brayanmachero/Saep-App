<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('modulos')) {
            DB::table('modulos')->where('slug', 'publicaciones_prevencion')
                ->update(['nombre' => 'Publicaciones PDR', 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('modulos')) {
            DB::table('modulos')->where('slug', 'publicaciones_prevencion')
                ->update(['nombre' => 'Publicaciones Prevención', 'updated_at' => now()]);
        }
    }
};
