<?php

namespace App\Models;

use App\Enums\ObjectType;
use App\Observers\ProjectAuditObserver;
use App\Security\MasterKey;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;
use SensitiveParameter;

/**
 * Immutable content of one object version. Sensitive types are encrypted
 * with the master key; binary content is base64 encoded before storage.
 */
#[ObservedBy(ProjectAuditObserver::class)]
class ObjectVersion extends Model
{
    public const UPDATED_AT = null;

    protected $hidden = ['content'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Object versions are immutable.'));
        static::deleting(fn () => throw new LogicException('Object versions are immutable.'));
    }

    public static function fromContent(
        ConfigObject $object,
        int $version,
        #[SensitiveParameter] string $content,
        ?User $author = null,
        ?string $filename = null,
        ?int $restoredFromVersion = null,
    ): self {
        $stored = $object->type === ObjectType::Binary ? base64_encode($content) : $content;
        $encrypt = $object->type->isSensitive();

        $record = new self;
        $record->forceFill([
            'config_object_id' => $object->getKey(),
            'version' => $version,
            'content' => $encrypt ? app(MasterKey::class)->encrypter()->encryptString($stored) : $stored,
            'is_encrypted' => $encrypt,
            'size' => strlen($content),
            'filename' => $filename,
            'restored_from_version' => $restoredFromVersion,
            'created_by' => $author?->getKey(),
        ])->save();

        return $record->setRelation('configObject', $object);
    }

    /**
     * Decrypted (and for binaries decoded) content.
     */
    public function plaintext(): string
    {
        $stored = $this->is_encrypted
            ? app(MasterKey::class)->encrypter()->decryptString($this->content)
            : $this->content;

        return $this->configObject->type === ObjectType::Binary ? base64_decode($stored, true) : $stored;
    }

    /**
     * Record that the content of these versions was handed out. Written past
     * the model events, which keep the versions themselves immutable.
     *
     * @param  iterable<self>  $versions
     */
    public static function markAccessed(iterable $versions): void
    {
        $now = now();
        $ids = [];

        foreach ($versions as $version) {
            $version->setRawAttributes([...$version->getAttributes(), 'last_accessed_at' => $now], true);
            $ids[] = $version->getKey();
        }

        if ($ids !== []) {
            static::query()->whereKey($ids)->toBase()->update(['last_accessed_at' => $now]);
        }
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
            'is_encrypted' => 'boolean',
            'size' => 'integer',
            'restored_from_version' => 'integer',
            'created_at' => 'datetime',
            'last_accessed_at' => 'datetime',
        ];
    }
}
