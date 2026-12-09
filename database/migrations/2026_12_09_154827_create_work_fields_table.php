<?php

use App\Enums\ManagementArea;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Catálogo de campos de operación (ej.: PORE, SAN MARTIN) que administra
 * TI. Cada campo pertenece a una zona (la gerencia: Zona 1..5 o
 * Administración) y puede ligarse al proyecto/contrato que lo atiende.
 *
 * Se llena con los campos que ya estaban escritos a mano en usuarios e
 * inventario, para que la lista arranque con lo que existe.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Un primer intento en producción falló a mitad del llenado y dejó la
        // tabla creada (MySQL no revierte DDL): se recrea para poder reintentar.
        Schema::dropIfExists('work_fields');

        Schema::create('work_fields', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('management_area', 120)->nullable()->comment('Zona del campo (valor de ManagementArea)');
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'management_area']);
        });

        $this->importExistingFields();
    }

    public function down(): void
    {
        Schema::dropIfExists('work_fields');
    }

    /**
     * Pasa al catálogo los campos ya escritos en usuarios y activos. La
     * zona se toma de la gerencia de esos registros solo si todos
     * coinciden; si hay mezcla queda vacía para que TI la defina.
     */
    protected function importExistingFields(): void
    {
        $validZones = ManagementArea::values();
        $fields = [];

        foreach (['users', 'assets'] as $table) {
            DB::table($table)
                ->whereNotNull('field')
                ->where('field', '!=', '')
                ->select(['field', 'management_area'])
                ->orderBy('id')
                ->each(function (object $row) use (&$fields, $validZones): void {
                    $name = trim(preg_replace('/\s+/', ' ', (string) $row->field));

                    if ($name === '') {
                        return;
                    }

                    // Sin tildes ni mayúsculas, igual que compara la columna única en MySQL
                    // ("Bogotá" y "bogota" son el mismo campo).
                    $key = Str::lower(Str::ascii($name));
                    $fields[$key] ??= ['name' => $name, 'zones' => []];

                    if (in_array($row->management_area, $validZones, true)) {
                        $fields[$key]['zones'][$row->management_area] = true;
                    }
                });
        }

        $now = now();

        foreach ($fields as $field) {
            DB::table('work_fields')->insertOrIgnore([
                'name' => mb_substr($field['name'], 0, 100),
                'management_area' => count($field['zones']) === 1 ? array_key_first($field['zones']) : null,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }
};
