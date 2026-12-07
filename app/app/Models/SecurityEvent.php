<?php

namespace App\Models;

use App\Enums\SecurityEventType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

/**
 * Append-only record of a security-relevant action. Never store secret
 * values, passwords or token plaintext in the context.
 */
#[Fillable(['type', 'user_id', 'subject_user_id', 'email', 'ip_address', 'user_agent', 'context'])]
class SecurityEvent extends Model
{
    public const UPDATED_AT = null;

    /**
     * Record an event for the current request.
     *
     * @param  array<string, mixed>  $context
     */
    public static function record(
        SecurityEventType $type,
        ?User $user = null,
        ?User $subject = null,
        ?string $email = null,
        array $context = [],
    ): self {
        $request = request();

        return static::create([
            'type' => $type,
            'user_id' => $user?->getKey(),
            'subject_user_id' => $subject?->getKey(),
            'email' => $email ?? $user?->email,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'context' => $context ?: null,
        ]);
    }

    /**
     * Record an event performed by the currently authenticated user (if any).
     *
     * @param  array<string, mixed>  $context
     */
    public static function recordByCurrentUser(SecurityEventType $type, array $context = []): self
    {
        $user = Auth::user();

        return static::record($type, $user instanceof User ? $user : null, context: $context);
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
    public function subjectUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'subject_user_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => SecurityEventType::class,
            'context' => 'array',
            'created_at' => 'datetime',
        ];
    }
}
