<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Contrato del solicitante al crear el ticket (del campo de su perfil o de
 * los equipos que tiene asignados). Se guarda en el ticket para filtrar y
 * para que el historial no cambie si la persona pasa a otro contrato.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->foreignId('requester_project_id')->nullable()->after('requester_field')
                ->constrained('projects')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('requester_project_id');
        });
    }
};
