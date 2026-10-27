@php
    // 1 = connected the whole bucket, 0 = never connected, in between = partly; null = nothing known.
    $color = fn (?float $ratio): string => match (true) {
        $ratio === null => 'rgb(156 163 175 / 0.35)',
        $ratio >= 0.99 => 'var(--success-500)',
        $ratio <= 0.01 => 'var(--danger-500)',
        default => 'var(--warning-500)',
    };

    $state = fn (?float $ratio): string => match (true) {
        $ratio === null => __('Pas de données'),
        $ratio >= 0.99 => __('Connecté'),
        $ratio <= 0.01 => __('Hors ligne'),
        default => __('Partiellement connecté'),
    };

    $legend = [
        [0.5, __('Partiellement connecté')],
        [1.0, __('Connecté')],
        [0.0, __('Hors ligne')],
        [null, __('Pas de données')],
    ];
@endphp

<x-filament-widgets::widget wire:poll.60s>
    <x-filament::section :heading="__('Disponibilité des panneaux')" :description="__('Chaque barre = :step, depuis le :from', ['step' => $step, 'from' => $from])">
        <x-slot name="afterHeader">
            <x-filament::input.wrapper>
                <x-filament::input.select wire:model.live="period">
                    @foreach ($this->periods() as $key => $option)
                        <option value="{{ $key }}">{{ $option['label'] }}</option>
                    @endforeach
                </x-filament::input.select>
            </x-filament::input.wrapper>
        </x-slot>

        @forelse ($rows as $row)
            {{-- Inline styles: the admin theme only compiles the classes it already knows. --}}
            <div style="display: flex; align-items: center; gap: 1rem; padding: 0.5rem 0;">
                <div style="width: 10rem; flex-shrink: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" class="text-sm font-medium" title="{{ $row['display']->identifier }}">
                    {{ $row['display']->name }}
                </div>
                <div style="display: flex; flex: 1; min-width: 0; height: 1.5rem; gap: 1px;">
                    @foreach ($row['buckets'] as $bucket)
                        <div
                            style="flex: 1; height: 100%; border-radius: 2px; background-color: {{ $color($bucket['ratio']) }}"
                            x-data
                            x-tooltip="{
                                content: @js($bucket['label'].' · '.$state($bucket['ratio']).($bucket['ratio'] === null ? '' : ' ('.__(':percent % du temps', ['percent' => round($bucket['ratio'] * 100)]).')')),
                                theme: $store.theme,
                            }"
                        ></div>
                    @endforeach
                </div>
                <div style="width: 4.5rem; flex-shrink: 0; text-align: end; font-variant-numeric: tabular-nums;" class="text-sm">
                    {{ $row['uptime'] === null ? '—' : number_format($row['uptime'] * 100, 1, ',', ' ').' %' }}
                </div>
            </div>
            @if ($loop->last)
                <div style="display: flex; flex-wrap: wrap; gap: 1rem; padding-top: 0.75rem;" class="text-xs text-gray-500 dark:text-gray-400">
                    @foreach ($legend as [$ratio, $name])
                        <span style="display: inline-flex; align-items: center; gap: 0.375rem;">
                            <span style="width: 0.75rem; height: 0.75rem; border-radius: 2px; background-color: {{ $color($ratio) }}"></span>
                            {{ $name }}
                        </span>
                    @endforeach
                </div>
            @endif
        @empty
            <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('Aucun panneau configuré.') }}</p>
        @endforelse
    </x-filament::section>
</x-filament-widgets::widget>
