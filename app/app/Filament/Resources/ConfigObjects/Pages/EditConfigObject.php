<?php

namespace App\Filament\Resources\ConfigObjects\Pages;

use App\Enums\ObjectType;
use App\Filament\Resources\ConfigObjects\ConfigObjectResource;
use App\Filament\Resources\ConfigObjects\Pages\Concerns\ExtractsObjectContent;
use App\Models\ConfigObject;
use App\Models\Environment;
use App\Models\User;
use App\Support\CurrentOrganization;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Metadata changes update the object; new content creates a new version.
 * Sensitive content is never pre-filled, so it does not end up in the page.
 */
class EditConfigObject extends EditRecord
{
    use ExtractsObjectContent;

    protected static string $resource = ConfigObjectResource::class;

    public function mount(int|string $record): void
    {
        parent::mount($record);

        CurrentOrganization::follow($this->getRecord()->project);
    }

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            DeleteAction::make()
                ->modalDescription(__('The object and all of its versions will be deleted permanently.')),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var ConfigObject $object */
        $object = $this->getRecord();

        if (! $object->type->isSensitive() && $object->latestVersion !== null) {
            $data[$object->type->isMultiline() ? 'content_text' : 'content_value'] = $object->latestVersion->plaintext();
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var ConfigObject $record */
        $type = $record->type;
        [$data, $content, $filename] = $this->extractContent($data, $type);

        // Project and type are fixed after creation; name and environment can change.
        $data = array_intersect_key($data, array_flip(['environment_id', 'name', 'description', 'valid_from', 'valid_until']));
        $data['environment_id'] = Environment::query()
            ->where('project_id', $record->project_id)
            ->whereKey($data['environment_id'] ?? null)
            ->value('id');

        return DB::transaction(function () use ($record, $data, $content, $filename, $type): ConfigObject {
            $record->update($data);

            $changed = $type->isSensitive()
                ? filled($content)
                : $content !== null && $content !== $record->latestVersion?->plaintext();

            if ($changed) {
                $user = Auth::user();
                $record->addVersion($content, $user instanceof User ? $user : null, $filename ?? ($type === ObjectType::Binary ? null : $record->latestVersion?->filename));
            }

            return $record;
        });
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
