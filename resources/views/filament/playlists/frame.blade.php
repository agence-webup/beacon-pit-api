@php
    $scale = $scale ?? 3;
    $compact = $compact ?? false;
    $screenWidth = 64 * $scale;
    $screenHeight = 32 * $scale;
@endphp

@if ($compact)
    <div
        title="{{ $frame->contentName }}"
        style="width: {{ $screenWidth }}px; height: {{ $screenHeight }}px; background: #000; line-height: 0;"
    >
        {!! $frame->svg($scale) !!}
    </div>
@else
    <article
        style="width: 220px; box-sizing: border-box; border: 1px solid color-mix(in srgb, currentColor 25%, transparent); border-radius: 12px; padding: 12px; {{ $frame->enabled ? '' : 'opacity: 0.55;' }}"
    >
        <div style="display: flex; justify-content: space-between; gap: 8px; font-size: 12px; margin-bottom: 8px;">
            <strong>{{ $frame->order }}</strong>
            <span>{{ $frame->durationSeconds }} s</span>
        </div>
        <div style="width: {{ $screenWidth }}px; height: {{ $screenHeight }}px; background: #000; line-height: 0; border-radius: 4px; overflow: hidden;">
            {!! $frame->svg($scale) !!}
        </div>
        <p style="margin: 8px 0 0; font-weight: 600;">{{ $frame->contentName }}</p>
        <p style="margin: 4px 0 0; font-size: 12px;">
            {{ $frame->displayModeLabel() }}
            @if ($frame->direction)
                · {{ $frame->directionLabel() }}
            @endif
            @if ($frame->speed)
                · {{ $frame->speed }}
            @endif
        </p>
        @unless ($frame->enabled)
            <p style="margin: 4px 0 0; font-size: 12px;">Désactivé</p>
        @endunless
    </article>
@endif
