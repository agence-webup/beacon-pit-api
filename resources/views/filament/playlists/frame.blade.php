@php
    $scale = $scale ?? 3;
    $compact = $compact ?? false;
    $screenWidth = \App\Support\Preview\Panel::Width * $scale;
    $screenHeight = \App\Support\Preview\Panel::Height * $scale;
@endphp

@if ($compact)
    <div
        title="{{ $frame->contentName }}"
        class="bg-black leading-none"
        style="width: {{ $screenWidth }}px; height: {{ $screenHeight }}px;"
    >
        {!! $frame->svg($scale) !!}
    </div>
@else
    <article @class([
        'box-border w-[220px] rounded-xl border border-gray-200 p-3 dark:border-white/10',
        'opacity-55' => ! $frame->enabled,
    ])>
        <div class="mb-2 flex justify-between gap-2 text-xs">
            <strong>{{ $frame->order }}</strong>
            <span>{{ $frame->durationSeconds }} s</span>
        </div>
        <div
            class="overflow-hidden rounded bg-black leading-none"
            style="width: {{ $screenWidth }}px; height: {{ $screenHeight }}px;"
        >
            {!! $frame->svg($scale) !!}
        </div>
        <p class="mt-2 font-semibold">{{ $frame->contentName }}</p>
        <p class="mt-1 text-xs text-gray-600 dark:text-gray-400">
            {{ $frame->displayModeLabel() }}
            @if ($frame->direction)
                · {{ $frame->directionLabel() }}
            @endif
            @if ($frame->transitionDurationMs)
                · {{ $frame->transitionDurationMs }} ms
            @endif
        </p>
        @unless ($frame->enabled)
            <p class="mt-1 text-xs text-gray-600 dark:text-gray-400">{{ __('Désactivé') }}</p>
        @endunless
    </article>
@endif
