<?php

namespace App\Livewire;

use App\Models\User;
use App\Support\CurrentOrganization;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Livewire\Component;

/**
 * Selection of the active organization at the top of the sidebar.
 */
class OrganizationSwitcher extends Component
{
    public string $organization = '';

    public string $returnUrl = '';

    public function mount(): void
    {
        $this->organization = (string) CurrentOrganization::id();
        $this->returnUrl = $this->listUrl() ?? url()->current();
    }

    /**
     * Record and create pages belong to one organization, so switching leaves
     * them for the resource's list. Otherwise opening the record would switch
     * straight back.
     */
    private function listUrl(): ?string
    {
        $route = request()->route()?->getName();

        if ($route === null || ! preg_match('/\.(view|edit|create)$/', $route)) {
            return null;
        }

        $index = preg_replace('/\.(view|edit|create)$/', '.index', $route);

        return Route::has($index) ? route($index) : null;
    }

    public function updatedOrganization(string $value): void
    {
        $user = Auth::user();
        $id = (int) $value;

        if ($user instanceof User && array_key_exists($id, CurrentOrganization::options($user))) {
            CurrentOrganization::set($id);
        }

        $this->redirect($this->returnUrl ?: filament()->getUrl());
    }

    public function render(): View
    {
        $user = Auth::user();

        return view('livewire.organization-switcher', [
            'options' => $user instanceof User ? CurrentOrganization::options($user) : [],
        ]);
    }
}
