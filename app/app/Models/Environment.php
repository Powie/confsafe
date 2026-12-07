<?php

namespace App\Models;

use App\Observers\ProjectAuditObserver;
use Database\Factories\EnvironmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Exactly one environment per project is the default: the first one becomes
 * default automatically, marking another as default unmarks the previous one,
 * and deleting the default promotes the next environment.
 */
#[ObservedBy(ProjectAuditObserver::class)]
#[Fillable(['project_id', 'slug', 'name', 'description', 'is_default'])]
class Environment extends Model
{
    /** @use HasFactory<EnvironmentFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::creating(function (Environment $environment): void {
            if (! static::query()->where('project_id', $environment->project_id)->exists()) {
                $environment->is_default = true;
            }
        });

        static::updating(function (Environment $environment): void {
            // The default can only move by marking another environment as default.
            if ($environment->isDirty('is_default') && ! $environment->is_default) {
                $environment->is_default = true;
            }
        });

        static::saved(function (Environment $environment): void {
            if ($environment->is_default) {
                static::query()
                    ->where('project_id', $environment->project_id)
                    ->whereKeyNot($environment->getKey())
                    ->where('is_default', true)
                    ->update(['is_default' => false]);
            }
        });

        static::deleted(function (Environment $environment): void {
            if ($environment->is_default) {
                static::query()
                    ->where('project_id', $environment->project_id)
                    ->orderBy('slug')
                    ->first()
                    ?->update(['is_default' => true]);
            }
        });
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return HasMany<ConfigObject, $this>
     */
    public function configObjects(): HasMany
    {
        return $this->hasMany(ConfigObject::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
        ];
    }
}
