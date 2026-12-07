<?php

namespace App\Filament\Resources\ConfigObjects\Pages;

use App\Enums\ObjectType;
use App\Filament\Resources\ConfigObjects\ConfigObjectResource;
use App\Filament\Resources\ConfigObjects\Pages\Concerns\ExtractsObjectContent;
use App\Models\ConfigObject;
use App\Models\Environment;
use App\Models\Project;
use App\Models\User;
use App\Support\CurrentOrganization;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class CreateConfigObject extends CreateRecord
{
    use ExtractsObjectContent;

    protected static string $resource = ConfigObjectResource::class;

    /**
     * Coming from a project page (?project=ID), the object is created in that
     * project's organization.
     */
    public function mount(): void
    {
        $project = $this->requestedProject();

        if ($project !== null) {
            CurrentOrganization::follow($project);
        }

        parent::mount();
    }

    /**
     * Preselect the project when coming from a project page (?project=ID).
     */
    protected function afterFill(): void
    {
        $project = $this->requestedProject();

        if ($project !== null) {
            $this->form->fill([...$this->form->getRawState(), 'project_id' => $project->getKey()]);
        }
    }

    private function requestedProject(): ?Project
    {
        $projectId = request()->integer('project');
        $user = Auth::user();

        return $projectId && $user instanceof User
            ? ConfigObjectResource::editableProjects($user)->whereKey($projectId)->first()
            : null;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $user = Auth::user();
        $project = Project::findOrFail($data['project_id']);

        // The project select only offers editable projects, but never trust the submitted ID.
        abort_unless($user instanceof User && $user->can('update', $project), 403);

        if (filled($data['environment_id'] ?? null)) {
            abort_unless(Environment::whereKey($data['environment_id'])->where('project_id', $project->getKey())->exists(), 422);
        }

        $type = ObjectType::from($data['type'] instanceof ObjectType ? $data['type']->value : $data['type']);
        [$data, $content, $filename] = $this->extractContent($data, $type);

        return DB::transaction(function () use ($data, $content, $filename, $user): ConfigObject {
            $object = ConfigObject::create([...$data, 'environment_id' => $data['environment_id'] ?: null, 'created_by' => $user->getKey()]);
            $object->addVersion($content ?? '', $user, $filename);

            return $object;
        });
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
