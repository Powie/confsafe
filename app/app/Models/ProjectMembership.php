<?php

namespace App\Models;

use App\Enums\ProjectRole;
use App\Observers\ProjectAuditObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Relations\Pivot;

#[ObservedBy(ProjectAuditObserver::class)]
class ProjectMembership extends Pivot
{
    public $incrementing = true;

    protected $table = 'project_user';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => ProjectRole::class,
        ];
    }
}
