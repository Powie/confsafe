<?php

namespace App\Filament\Widgets;

use App\Models\ConfigObject;
use App\Models\Environment;
use App\Models\Project;
use App\Models\User;
use App\Support\CurrentOrganization;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

class ConfsafeStatsOverview extends StatsOverviewWidget
{
    protected function getStats(): array
    {
        $user = Auth::user();

        if (! $user instanceof User) {
            return [];
        }

        $organizationId = CurrentOrganization::id();

        $counts = Cache::remember(
            "dashboard-stats:user:{$user->getKey()}:organization:".($organizationId ?? 'none'),
            now()->addMinutes(5),
            function () use ($user): array {
                $projects = CurrentOrganization::apply(Project::query()->accessibleBy($user));
                $objects = ConfigObject::query()->whereHas('project', fn (Builder $query) => CurrentOrganization::apply($query->accessibleBy($user)));
                $now = now();

                return [
                    'projects' => (clone $projects)->count(),
                    'environments' => Environment::query()->whereIn('project_id', (clone $projects)->select('projects.id'))->count(),
                    'objects' => (clone $objects)->count(),
                    'expired' => (clone $objects)->whereNotNull('valid_until')->where('valid_until', '<=', $now)->count(),
                    'expiring' => (clone $objects)
                        ->where('valid_until', '>', $now)
                        ->where('valid_until', '<=', $now->copy()->addDays(14))
                        ->count(),
                ];
            },
        );

        return [
            Stat::make(__('Projects'), $counts['projects']),
            Stat::make(__('Environments'), $counts['environments']),
            Stat::make(__('Objects'), $counts['objects']),
            Stat::make(__('Expired objects'), $counts['expired'])
                ->color('danger'),
            Stat::make(__('Expiring within 14 days'), $counts['expiring'])
                ->color('warning'),
        ];
    }
}
