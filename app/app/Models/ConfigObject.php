<?php

namespace App\Models;

use App\Enums\ObjectType;
use App\Import\DotenvParser;
use App\Observers\ProjectAuditObserver;
use Carbon\CarbonInterface;
use Database\Factories\ConfigObjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

/**
 * A named, typed and versioned value of a project, optionally scoped to one
 * environment. Content lives in immutable {@see ObjectVersion} records.
 */
#[ObservedBy(ProjectAuditObserver::class)]
#[Fillable(['project_id', 'environment_id', 'name', 'type', 'description', 'valid_from', 'valid_until', 'created_by'])]
class ConfigObject extends Model
{
    /** @use HasFactory<ConfigObjectFactory> */
    use HasFactory;

    /**
     * Names become environment variable names: letters, digits, "_" and "-", at most 64 characters.
     */
    public const NAME_PATTERN = '/^[A-Za-z0-9_-]{1,64}$/';

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return BelongsTo<Environment, $this>
     */
    public function environment(): BelongsTo
    {
        return $this->belongsTo(Environment::class);
    }

    /**
     * @return HasMany<ObjectVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(ObjectVersion::class);
    }

    /**
     * @return HasMany<SecretShare, $this>
     */
    public function shares(): HasMany
    {
        return $this->hasMany(SecretShare::class);
    }

    /**
     * @return HasOne<ObjectVersion, $this>
     */
    public function latestVersion(): HasOne
    {
        return $this->hasOne(ObjectVersion::class)->latestOfMany('version');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Address used by the CLI: organization.project[.environment].name
     */
    public function address(): string
    {
        return collect([$this->project->organization->slug, $this->project->slug, $this->environment?->slug, $this->name])->filter()->implode('.');
    }

    public function isValidAt(?CarbonInterface $moment = null): bool
    {
        $moment ??= now();

        return ($this->valid_from === null || $this->valid_from->lessThanOrEqualTo($moment))
            && ($this->valid_until === null || $this->valid_until->greaterThan($moment));
    }

    /**
     * @param  Builder<ConfigObject>  $query
     */
    public function scopeValidAt(Builder $query, ?CarbonInterface $moment = null): void
    {
        $moment ??= now();

        $query
            ->where(fn (Builder $from) => $from->whereNull('valid_from')->orWhere('valid_from', '<=', $moment))
            ->where(fn (Builder $until) => $until->whereNull('valid_until')->orWhere('valid_until', '>', $moment));
    }

    /**
     * Store new content as the next version.
     */
    public function addVersion(
        #[SensitiveParameter] string $content,
        ?User $author = null,
        ?string $filename = null,
        ?int $restoredFromVersion = null,
    ): ObjectVersion {
        return DB::transaction(function () use ($content, $author, $filename, $restoredFromVersion): ObjectVersion {
            $next = (int) static::query()->whereKey($this->getKey())->lockForUpdate()->value('current_version') + 1;

            $version = ObjectVersion::fromContent($this, $next, $content, $author, $filename, $restoredFromVersion);

            $this->forceFill(['current_version' => $next])->save();
            $this->setRelation('latestVersion', $version);

            return $version;
        });
    }

    /**
     * The KEY => VALUE pairs of a list object's content ({@see ObjectType::isList()}).
     *
     * @return array<string, string>
     */
    public static function listEntries(#[SensitiveParameter] string $content): array
    {
        return app(DotenvParser::class)->parse($content)['values'];
    }

    /**
     * Restore an earlier version by copying its content into a new version.
     */
    public function restoreVersion(ObjectVersion $version, ?User $author = null): ObjectVersion
    {
        return $this->addVersion($version->plaintext(), $author, $version->filename, $version->version);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => ObjectType::class,
            'valid_from' => 'datetime',
            'valid_until' => 'datetime',
            'expiry_notified_until' => 'datetime',
            'expiry_notified_days' => 'integer',
            'current_version' => 'integer',
        ];
    }
}
