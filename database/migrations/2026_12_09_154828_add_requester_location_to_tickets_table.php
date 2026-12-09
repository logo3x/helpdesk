<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Zona y campo del solicitante al momento de crear el ticket. Se guardan
 * en el ticket (no solo en el perfil) para que el historial no cambie si
 * la persona se traslada de campo después.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->string('requester_zone', 120)->nullable()->after('requester_id');
            $table->string('requester_field', 100)->nullable()->after('requester_zone');

            $table->index('requester_zone');
            $table->index('requester_field');
        });
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropIndex(['requester_zone']);
            $table->dropIndex(['requester_field']);
            $table->dropColumn(['requester_zone', 'requester_field']);
        });
    }
};
