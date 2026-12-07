<x-filament-panels::page>
    <x-filament::section icon="heroicon-o-heart">
        <x-slot name="heading">
            {{ __('System status') }}
        </x-slot>

        <x-slot name="description">
            {{ __('Scheduler and queue worker report a heartbeat every few minutes.') }}
        </x-slot>

        <dl style="display: grid; grid-template-columns: minmax(8rem, max-content) 1fr; gap: 0.75rem 1.5rem; margin: 0;">
            @foreach ($this->statusChecks() as $check)
                <dt style="font-weight: 600; font-size: 0.875rem;">{{ $check['label'] }}</dt>
                <dd style="margin: 0; font-size: 0.875rem;">
                    @if ($check['state'] === 'info')
                        {{ $check['value'] }}
                    @else
                        <x-filament::badge :color="$check['state'] === 'ok' ? 'success' : $check['state']" style="display: inline-flex;">
                            {{ $check['value'] }}
                        </x-filament::badge>
                    @endif
                </dd>
            @endforeach
        </dl>
    </x-filament::section>

    {{ $this->content }}
</x-filament-panels::page>
