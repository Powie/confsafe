{{-- Shown once after creating an API token. The plaintext only lives in this component's state. --}}
<div style="padding: 1rem 1.5rem;">
    <x-filament::section icon="heroicon-o-key" icon-color="warning">
        <x-slot name="heading">
            {{ __('Copy the new token now') }}
        </x-slot>

        <x-slot name="description">
            {{ __('It is shown only once and cannot be displayed again.') }}
        </x-slot>

        <div x-data="{ copied: false }" style="display: flex; gap: 0.5rem; align-items: center;">
            <x-filament::input.wrapper style="flex: 1;">
                <x-filament::input
                    type="text"
                    readonly
                    :value="$token"
                    style="font-family: ui-monospace, monospace;"
                    x-on:focus="$event.target.select()"
                />
            </x-filament::input.wrapper>

            <x-filament::button
                color="gray"
                icon="heroicon-o-clipboard"
                x-on:click="window.navigator.clipboard.writeText(@js($token)); copied = true"
            >
                <span x-show="! copied">{{ __('Copy') }}</span>
                <span x-show="copied" x-cloak>{{ __('Copied') }}</span>
            </x-filament::button>

            <x-filament::button wire:click="dismissIssuedToken">
                {{ __('Done') }}
            </x-filament::button>
        </div>
    </x-filament::section>
</div>
