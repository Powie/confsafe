<div>
    @if (count($options) > 0)
        <div class="px-2 pb-4">
            <label for="organization-switcher" class="sr-only">{{ __('Organization') }}</label>
            <x-filament::input.wrapper prefix-icon="heroicon-o-building-office-2">
                <x-filament::input.select id="organization-switcher" wire:model.live="organization">
                    @foreach ($options as $id => $name)
                        <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                </x-filament::input.select>
            </x-filament::input.wrapper>
        </div>
    @endif
</div>
