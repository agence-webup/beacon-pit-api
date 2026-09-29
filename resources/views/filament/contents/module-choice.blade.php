@php
    $cardMinWidth = max(200, (int) ($cardMinWidth ?? 240));
@endphp

<div
    style="display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, {{ $cardMinWidth }}px), 1fr)); gap: 12px;"
>
    @foreach ($choices as $choice)
        <label
            style="display: flex; flex-direction: column; gap: 8px; margin: 0; min-width: 0; padding: 12px; border-radius: 12px; border: 2px solid {{ $field->getState() === $choice['key'] ? 'currentColor' : 'color-mix(in srgb, currentColor 25%, transparent)' }}; cursor: pointer;"
        >
            <input
                type="radio"
                value="{{ $choice['key'] }}"
                wire:model.live="{{ $field->getStatePath() }}"
                style="margin: 0;"
            />
            @if ($choice['svg'])
                <div style="width: 100%; max-width: 128px; aspect-ratio: 2 / 1; background: #000; line-height: 0; border-radius: 4px; overflow: hidden;">
                    {!! $choice['svg'] !!}
                </div>
            @endif
            <span>
                <strong style="display: block;">{{ $choice['label'] }}</strong>
                <span style="display: block; margin-top: 4px; font-size: 12px;">{{ $choice['description'] }}</span>
            </span>
        </label>
    @endforeach
</div>
