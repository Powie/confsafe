<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One API request: which token read what, and with which result. Never
 * contains object content or token plaintext.
 */
#[Fillable(['api_token_id', 'project_id', 'config_object_id', 'action', 'address', 'version', 'status', 'error', 'ip_address', 'user_agent'])]
class ApiAccessLog extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return BelongsTo<ApiToken, $this>
     */
    public function apiToken(): BelongsTo
    {
        return $this->belongsTo(ApiToken::class);
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return BelongsTo<ConfigObject, $this>
     */
    public function configObject(): BelongsTo
    {
        return $this->belongsTo(ConfigObject::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'status' => 'integer',
            'created_at' => 'datetime',
        ];
    }
}
