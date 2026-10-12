@php
    $divided = $divided ?? false;
@endphp

<div @class([
    'module-preview',
    'module-preview--divided border-t border-gray-200 pt-6 lg:self-stretch lg:border-t-0 lg:border-s lg:pt-0 lg:ps-6 dark:border-white/10' => $divided,
    'w-full min-w-0',
])>
    <div @class(['lg:sticky lg:top-4' => $divided])>
        {{-- shrink-0 keeps the ratio from being squashed --}}
        <div
            class="w-full shrink-0 overflow-hidden rounded bg-black leading-none [&>svg]:block [&>svg]:size-full [&>svg]:[image-rendering:pixelated]"
            style="aspect-ratio: {{ $width }} / {{ $height }};"
        >
            {!! $svg !!}
        </div>
        <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">{{ $caption }}</p>
    </div>
</div>
