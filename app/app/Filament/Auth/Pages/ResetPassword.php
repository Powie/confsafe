<?php

namespace App\Filament\Auth\Pages;

use Filament\Auth\Http\Responses\Contracts\PasswordResetResponse;
use Filament\Auth\Pages\PasswordReset\ResetPassword as FilamentResetPassword;
use Filament\Schemas\Schema;
use SensitiveParameter;

class ResetPassword extends FilamentResetPassword
{
    /**
     * @var array<string, mixed>
     */
    public array $data = [];

    public function form(Schema $schema): Schema
    {
        return parent::form($schema)->statePath('data');
    }

    public function mount(?string $email = null, #[SensitiveParameter] ?string $token = null): void
    {
        parent::mount($email, $token);

        $this->email = $this->data['email'] ?? $this->email;
    }

    public function resetPassword(): ?PasswordResetResponse
    {
        $this->email = $this->data['email'] ?? $this->email;

        return parent::resetPassword();
    }
}
