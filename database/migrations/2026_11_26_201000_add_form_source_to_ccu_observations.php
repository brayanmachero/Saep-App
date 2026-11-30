<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('observaciones_conducta_ccu', function (Blueprint $t) {
            $t->string('kizeo_form_id', 32)->default('1156826')->index();
            $t->dropUnique(['kizeo_data_id']);
            $t->unique(['kizeo_form_id', 'kizeo_data_id'], 'ccu_form_record_unique');
        });
    }

    public function down(): void
    {
        if (DB::table('observaciones_conducta_ccu')->where('kizeo_form_id', '!=', '1156826')->exists()) {
            throw new RuntimeException('No revertir con registros PDR: conservar el origen requiere esta columna.');
        }
        Schema::table('observaciones_conducta_ccu', function (Blueprint $t) {
            $t->dropUnique('ccu_form_record_unique');
            $t->dropIndex(['kizeo_form_id']);
            $t->dropColumn('kizeo_form_id');
            $t->unique('kizeo_data_id');
        });
    }
};
