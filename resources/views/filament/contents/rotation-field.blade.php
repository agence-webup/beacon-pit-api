@php
    $statePath = $getStatePath();
    $buttonClass = 'inline-flex size-10 cursor-pointer items-center justify-center rounded-lg border border-gray-300 bg-transparent text-gray-700 outline-none transition-colors hover:bg-gray-50 focus-visible:ring-2 focus-visible:ring-primary-500 dark:border-white/20 dark:text-gray-200 dark:hover:bg-white/5';
@endphp

{{-- The turn is counted in the browser, so quick successive clicks keep adding up (0 → 90 → 180 → 270 → 0…). --}}
<div
    x-data="{ rotation: $wire.$entangle('{{ $statePath }}', true) }"
    class="flex items-center gap-2"
>
    {{-- A block with an arrow curving to the left --}}
    <button
        type="button"
        title="{{ __('Pivoter vers la gauche') }}"
        aria-label="{{ __('Pivoter vers la gauche') }}"
        x-on:click="rotation = (((Number(rotation) || 0) - 90) % 360 + 360) % 360"
        class="{{ $buttonClass }}"
    >
        <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <rect x="9" y="11" width="10" height="9" rx="1.5" />
            <path d="M12 7H8a4 4 0 0 0-4 4" />
            <path d="M7 4 4 7l3 3" />
        </svg>
    </button>
    {{-- A block with an arrow curving to the right --}}
    <button
        type="button"
        title="{{ __('Pivoter vers la droite') }}"
        aria-label="{{ __('Pivoter vers la droite') }}"
        x-on:click="rotation = ((Number(rotation) || 0) + 90) % 360"
        class="{{ $buttonClass }}"
    >
        <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <rect x="5" y="11" width="10" height="9" rx="1.5" />
            <path d="M12 7h4a4 4 0 0 1 4 4" />
            <path d="m17 4 3 3-3 3" />
        </svg>
    </button>
    <span class="text-xs text-gray-600 dark:text-gray-400" x-text="(Number(rotation) || 0) + '°'"></span>
</div>
