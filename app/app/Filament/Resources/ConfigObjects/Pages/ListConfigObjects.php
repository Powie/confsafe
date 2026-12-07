<?php

namespace App\Filament\Resources\ConfigObjects\Pages;

use App\Filament\Resources\ConfigObjects\ConfigObjectResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListConfigObjects extends ListRecords
{
    protected static string $resource = ConfigObjectResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
