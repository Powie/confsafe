<?php

namespace App\Models;

use App\Enums\ProjectRole;
use App\Observers\ProjectAuditObserver;
use Database\Factories\ApiTokenFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use SensitiveParameter;

/**
 * Read-only API credential for one project, optionally limited to one
 * environment. Project tokens (user_id null) belong to the project, user
 * tokens to their creator. Only a SHA-256 hash is stored.
 */
#[ObservedBy(ProjectAuditObserver::class)]
#[Fillable(['name', 'project_id', 'environment_id', 'user_id', 'expires_at', 'created_by'])]
#[Hidden(['token_hash'])]
class ApiToken extends Model
{
    /** @use HasFactory<ApiTokenFactory> */
    use HasFactory;

    /** Random characters after the prefix (base62, about 285 bits). */
    private const RANDOM_LENGTH = 48;

    /**
     * Create a token and return it together with its plaintext, which is not stored.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{0: self, 1: string}
     */
    public static function issue(array $attributes): array
    {
        $token = new self($attributes);
        $plainText = $token->prefix().Str::random(self::RANDOM_LENGTH);

        $token->forceFill([
            'token_hash' => self::hash($plainText),
            'hint' => $token->prefix().'…'.substr($plainText, -4),
        ])->save();

        return [$token, $plainText];
    }

    public static function findByPlainText(#[SensitiveParameter] string $plainText): ?self
    {
        return static::query()->where('token_hash', self::hash($plainText))->first();
    }

    public static function hash(#[SensitiveParameter] string $plainText): string
    {
        return hash('sha256', $plainText);
    }

    public function isUserToken(): bool
    {
        return $this->user_id !== null;
    }

    public function prefix(): string
    {
        return $this->isUserToken()
            ? config('confsafe.tokens.user_prefix')
            : config('confsafe.tokens.project_prefix');
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && ! $this->expires_at->isFuture();
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    /**
     * User tokens stop working when their owner is deactivated or loses
     * project admin rights; readers have no API access.
     */
    public function ownerMayUseApi(): bool
    {
        if (! $this->isUserToken()) {
            return true;
        }

        $user = $this->user;

        return $user !== null
            && $user->is_active
            && ($user->administers($this->project) || $this->project->roleFor($user) === ProjectRole::Admin);
    }

    public function allowsEnvironment(?Environment $environment): bool
    {
        return $this->environment_id === null || $environment?->getKey() === $this->environment_id;
    }

    public function revoke(?User $by = null): void
    {
        $this->forceFill(['revoked_at' => now(), 'revoked_by' => $by?->getKey()])->save();
    }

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
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
            'last_used_at' => 'datetime',
        ];
    }
}
