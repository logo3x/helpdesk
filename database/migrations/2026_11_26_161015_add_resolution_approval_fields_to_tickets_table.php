<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Campos del flujo de aprobación de la resolución por el coordinador.
     */
    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->timestamp('resolution_submitted_at')->nullable()->after('resolved_at');
            $table->foreignId('resolution_submitted_by_id')->nullable()->after('resolution_submitted_at')
                ->constrained('users')->nullOnDelete();
            $table->timestamp('resolution_approved_at')->nullable()->after('resolution_submitted_by_id');
            $table->foreignId('resolution_approved_by_id')->nullable()->after('resolution_approved_at')
                ->constrained('users')->nullOnDelete();
            $table->unsignedInteger('resolution_rejected_count')->default(0)->after('resolution_approved_by_id');
        });
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('resolution_submitted_by_id');
            $table->dropConstrainedForeignId('resolution_approved_by_id');
            $table->dropColumn(['resolution_submitted_at', 'resolution_approved_at', 'resolution_rejected_count']);
        });
    }
};
