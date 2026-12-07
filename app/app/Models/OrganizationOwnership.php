<?php

namespace App\Models;

use App\Observers\ProjectAuditObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Relations\Pivot;

#[ObservedBy(ProjectAuditObserver::class)]
class OrganizationOwnership extends Pivot
{
    public $incrementing = true;

    protected $table = 'organization_user';
}
