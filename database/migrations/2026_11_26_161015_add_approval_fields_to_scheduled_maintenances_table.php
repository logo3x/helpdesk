<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Flujo de aprobación de mantenimientos programados: cuando un agente o
 * técnico marca "cumplido", el registro queda "por_aprobar" hasta que un
 * supervisor de su departamento (o un admin) lo apruebe o lo devuelva.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('scheduled_maintenances', function (Blueprint $table) {
            $table->enum('status', ['pendiente', 'por_aprobar', 'cumplido', 'no_cumplido'])
                ->default('pendiente')
                ->change();

            $table->timestamp('submitted_at')->nullable()->after('completed_at');
            $table->foreignId('submitted_by_id')->nullable()->after('submitted_at')
                ->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable()->after('submitted_by_id');
            $table->foreignId('approved_by_id')->nullable()->after('approved_at')
                ->constrained('users')->nullOnDelete();
            $table->timestamp('rejected_at')->nullable()->after('approved_by_id');
            $table->text('rejection_reason')->nullable()->after('rejected_at');
            $table->unsignedInteger('rejection_count')->default(0)->after('rejection_reason');
        });
    }

    public function down(): void
    {
        Schema::table('scheduled_maintenances', function (Blueprint $table) {
            $table->dropConstrainedForeignId('submitted_by_id');
            $table->dropConstrainedForeignId('approved_by_id');
            $table->dropColumn(['submitted_at', 'approved_at', 'rejected_at', 'rejection_reason', 'rejection_count']);
        });

        Schema::table('scheduled_maintenances', function (Blueprint $table) {
            $table->enum('status', ['pendiente', 'cumplido', 'no_cumplido'])
                ->default('pendiente')
                ->change();
        });
    }
};
