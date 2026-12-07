<x-filament-panels::page>
    <x-filament::section icon="heroicon-o-command-line">
        <x-slot name="heading">
            {{ __('Environment variables for the CLI') }}
        </x-slot>

        <x-slot name="description">
            {{ __('The confsafe CLI reads the server URL and the access token from CONFSAFE_URL and CONFSAFE_TOKEN. The variables apply to the current shell session. Replace the token with your own; in CI pipelines store both as masked CI/CD variables instead.') }}
        </x-slot>

        <div style="display: grid; gap: 1.5rem;">
            @foreach ($this->environmentExamples() as $example)
                <div x-data="{ copied: false }">
                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 0.5rem; margin-bottom: 0.5rem;">
                        <span style="font-weight: 600; font-size: 0.875rem;">{{ $example['label'] }}</span>

                        <x-filament::button
                            size="xs"
                            color="gray"
                            icon="heroicon-o-clipboard"
                            x-on:click="window.navigator.clipboard.writeText(@js($example['code'])); copied = true; setTimeout(() => copied = false, 2000)"
                        >
                            <span x-show="! copied">{{ __('Copy') }}</span>
                            <span x-show="copied" x-cloak>{{ __('Copied') }}</span>
                        </x-filament::button>
                    </div>

                    <pre style="margin: 0; padding: 0.75rem 1rem; overflow-x: auto; border-radius: 0.5rem; background: rgba(127, 127, 127, 0.12); font-family: ui-monospace, monospace; font-size: 0.875rem; line-height: 1.5;"><code>{{ $example['code'] }}</code></pre>
                </div>
            @endforeach
        </div>
    </x-filament::section>
</x-filament-panels::page>
