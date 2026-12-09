<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CannedResponse extends Model
{
    protected $fillable = [
        'title',
        'body',
        'category_id',
        'created_by_id',
        'is_shared',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_shared' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->where(fn ($q) => $q
            ->where('is_shared', true)
            ->orWhere('created_by_id', $user->id)
        )->where('is_active', true);
    }

    /**
     * Respuestas que el usuario puede insertar al responder un ticket:
     * activas, compartidas o creadas por él (visibleTo) y, si no es admin,
     * de categorías de su departamento o globales (sin categoría).
     *
     * @param  Builder<self>  $query
     */
    public function scopeAvailableFor(Builder $query, User $user): void
    {
        $query->visibleTo($user);

        if (! $user->hasAnyRole(['super_admin', 'admin']) && $user->department_id) {
            $query->where(fn ($q) => $q
                ->whereHas('category', fn ($sub) => $sub->where('department_id', $user->department_id))
                ->orWhereNull('category_id'));
        }
    }

    /**
     * Opciones [id => título] para los selectores de respuesta predefinida.
     *
     * @return array<int, string>
     */
    public static function optionsFor(?User $user): array
    {
        if (! $user) {
            return [];
        }

        return static::query()->availableFor($user)->orderBy('sort_order')->pluck('title', 'id')->all();
    }
}
