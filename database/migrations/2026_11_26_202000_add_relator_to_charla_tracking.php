<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kizeo_charla_tracking', fn (Blueprint $t) => $t->string('relator_nombre', 250)->nullable());
    }

    public function down(): void
    {
        Schema::table('kizeo_charla_tracking', fn (Blueprint $t) => $t->dropColumn('relator_nombre'));
    }
};
