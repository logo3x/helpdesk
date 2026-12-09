<?php

namespace App\Models;

use App\Enums\ManagementArea;
use Database\Factories\WorkFieldFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Campo de operación (ej.: PORE, SAN MARTIN) del catálogo que administra
 * TI. Pertenece a una zona (la gerencia del usuario: Zona 1..5 o
 * Administración) y opcionalmente al proyecto/contrato que lo atiende.
 *
 * Usuarios y activos guardan el nombre del campo en su columna `field`.
 */
class WorkField extends Model
{
    /** @use HasFactory<WorkFieldFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'management_area',
        'project_id',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'management_area' => ManagementArea::class,
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @param  Builder<self>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * Campos activos para un select, opcionalmente solo los de una zona.
     *
     * @return array<string, string> nombre => nombre
     */
    public static function options(?string $zone = null): array
    {
        return static::query()
            ->active()
            ->when($zone, fn (Builder $query) => $query->where('management_area', $zone))
            ->orderBy('name')
            ->pluck('name', 'name')
            ->all();
    }

    /** Campo del catálogo con ese nombre (sin distinguir mayúsculas). */
    public static function findByName(?string $name): ?self
    {
        if (blank($name)) {
            return null;
        }

        return static::query()->where('name', trim($name))->first();
    }
}
