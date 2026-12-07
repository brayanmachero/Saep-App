<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('talana_contratos',function(Blueprint$t){
            $t->boolean('activo_talana')->nullable();
            $t->timestamp('estado_talana_leido_en')->nullable();
        });
    }
    public function down(): void {
        Schema::table('talana_contratos',fn(Blueprint$t)=>$t->dropColumn(['activo_talana','estado_talana_leido_en']));
    }
};
