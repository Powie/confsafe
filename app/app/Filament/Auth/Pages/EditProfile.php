<?php

namespace App\Filament\Auth\Pages;

use Filament\Auth\Pages\EditProfile as FilamentEditProfile;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;

/**
 * Profile page with the user's interface language.
 */
class EditProfile extends FilamentEditProfile
{
    private bool $localeChanged = false;

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                $this->getNameFormComponent(),
                $this->getEmailFormComponent(),
                $this->getLocaleFormComponent(),
                $this->getPasswordFormComponent(),
                $this->getPasswordConfirmationFormComponent(),
                $this->getCurrentPasswordFormComponent(),
            ]);
    }

    protected function getLocaleFormComponent(): Component
    {
        return Select::make('locale')
            ->label(__('Language'))
            ->options(config('confsafe.locales'))
            ->placeholder(__('Browser language'))
            ->in(array_keys(config('confsafe.locales')));
    }

    protected function afterSave(): void
    {
        $this->localeChanged = $this->getUser()->wasChanged('locale');
    }

    /**
     * Reload the page after a language change so the whole interface switches.
     */
    protected function getRedirectUrl(): ?string
    {
        return $this->localeChanged ? static::getUrl() : parent::getRedirectUrl();
    }
}
