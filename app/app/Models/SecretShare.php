<?php

namespace App\Models;

use App\Observers\ProjectAuditObserver;
use App\Security\MasterKey;
use Database\Factories\SecretShareFactory;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use SensitiveParameter;

/**
 * One-time link to the content of an object version. The content is copied
 * (encrypted) when the link is created and erased when the link is viewed,
 * revoked or pruned after expiry.
 */
#[ObservedBy(ProjectAuditObserver::class)]
#[Hidden(['token_hash', 'content'])]
class SecretShare extends Model
{
    /** @use HasFactory<SecretShareFactory> */
    use HasFactory, MassPrunable;

    /**
     * @return array{0: self, 1: string} The share and its link token (not stored).
     */
    public static function issue(ObjectVersion $version, int $hours, ?User $creator): array
    {
        $token = Str::random(40);

        $share = new self;
        $share->forceFill([
            'config_object_id' => $version->config_object_id,
            'version' => $version->version,
            'token_hash' => self::hash($token),
            'content' => app(MasterKey::class)->encrypter()->encryptString($version->plaintext()),
            'expires_at' => now()->addHours($hours),
            'created_by' => $creator?->getKey(),
        ])->save();

        ObjectVersion::markAccessed([$version]);

        return [$share, $token];
    }

    public static function findByToken(#[SensitiveParameter] string $token): ?self
    {
        return static::query()->where('token_hash', self::hash($token))->first();
    }

    public static function hash(#[SensitiveParameter] string $token): string
    {
        return hash('sha256', $token);
    }

    public function isAvailable(): bool
    {
        return $this->consumed_at === null
            && $this->revoked_at === null
            && $this->expires_at->isFuture()
            && $this->content !== null;
    }

    /**
     * Mark the link as used and return its content. Only one caller can win,
     * even with concurrent requests; everyone else gets null.
     */
    public function consume(?string $ip): ?string
    {
        $encrypted = $this->content;

        $claimed = static::query()
            ->whereKey($this->getKey())
            ->whereNull('consumed_at')
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->whereNotNull('content')
            ->update(['consumed_at' => now(), 'consumed_ip' => $ip, 'content' => null, 'updated_at' => now()]);

        if ($claimed !== 1 || $encrypted === null) {
            return null;
        }

        $this->refresh();

        return app(MasterKey::class)->encrypter()->decryptString($encrypted);
    }

    public function revoke(): void
    {
        $this->forceFill(['revoked_at' => now(), 'content' => null])->save();
    }

    /**
     * Expired links are removed completely; the audit log keeps the history.
     *
     * @return Builder<SecretShare>
     */
    public function prunable(): Builder
    {
        return static::query()->where('expires_at', '<=', now());
    }

    /**
     * @return BelongsTo<ConfigObject, $this>
     */
    public function configObject(): BelongsTo
    {
        return $this->belongsTo(ConfigObject::class);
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
            'version' => 'integer',
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }
}
