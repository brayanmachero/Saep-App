<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('talana_kizeo_personal_continuities',function(Blueprint $t){
            $t->id();$t->string('rut',10)->unique();$t->unsignedBigInteger('contract_talana_id');
            $t->unsignedBigInteger('confirmed_by');$t->timestamp('confirmed_at');$t->text('reason');
            $t->timestamp('revoked_at')->nullable();$t->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('talana_kizeo_personal_continuities'); }
};
