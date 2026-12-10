<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prevention_posts', function (Blueprint $table) {
            $table->mediumText('body_html')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('prevention_posts', function (Blueprint $table) {
            $table->dropColumn('body_html');
        });
    }
};
