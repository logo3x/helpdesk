<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tareas libres del panel /soporte: un supervisor o admin asigna trabajo
 * puntual a un agente/técnico (no ligado a un ticket ni a un activo).
 * Si quien la entrega requiere aprobación, queda "por_aprobar" hasta que
 * un supervisor de su departamento (o un admin) la apruebe o la devuelva.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tasks', function (Blueprint $table) {
            $table->id();

            $table->string('title', 180);
            $table->text('description')->nullable();
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->foreignId('assigned_to_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('created_by_id')->constrained('users')->restrictOnDelete();

            $table->string('priority', 20)->default('media');
            $table->dateTime('due_at')->nullable();
            $table->string('status', 20)->default('pendiente');
            $table->unsignedTinyInteger('progress_percent')->default(0);
            $table->boolean('requires_evidence')->default(false);
            $table->text('completion_notes')->nullable();

            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('rejected_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->unsignedInteger('rejection_count')->default(0);
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();

            // Avisos de vencimiento: se notifica una sola vez por caso.
            $table->timestamp('notified_due_at')->nullable();
            $table->timestamp('notified_overdue_at')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'due_at']);
            $table->index(['assigned_to_id', 'status']);
            $table->index(['department_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tasks');
    }
};
