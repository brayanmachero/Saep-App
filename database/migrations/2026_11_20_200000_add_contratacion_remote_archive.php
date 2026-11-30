<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('postulantes_contratacion', function (Blueprint $table) {
            $table->json('archivo_sharepoint')->nullable();
            $table->timestamp('documentos_archivados_at')->nullable()->index();
            $table->json('documentos_purga_pendiente')->nullable();
        });
    }

    public function down(): void
    {
        // No recrea los originales eliminados: no ejecutar como reversión de datos.
        Schema::table('postulantes_contratacion', function (Blueprint $table) {
            $table->dropColumn(['archivo_sharepoint', 'documentos_archivados_at', 'documentos_purga_pendiente']);
        });
    }
};
