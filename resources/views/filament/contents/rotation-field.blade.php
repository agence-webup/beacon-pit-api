@php
    $statePath = $getStatePath();
    $buttonStyle = 'display: inline-flex; align-items: center; justify-content: center; width: 40px; height: 40px; border-radius: 8px; border: 1px solid color-mix(in srgb, currentColor 25%, transparent); background: transparent; color: inherit; cursor: pointer;';
@endphp

{{-- The turn is counted in the browser, so quick successive clicks keep adding up (0 → 90 → 180 → 270 → 0…). --}}
<div
    x-data="{ rotation: $wire.$entangle('{{ $statePath }}', true) }"
    style="display: flex; align-items: center; gap: 8px;"
>
    {{-- A block with an arrow curving to the left --}}
    <button
        type="button"
        title="Pivoter vers la gauche"
        aria-label="Pivoter vers la gauche"
        x-on:click="rotation = (((Number(rotation) || 0) - 90) % 360 + 360) % 360"
        style="{{ $buttonStyle }}"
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
        title="Pivoter vers la droite"
        aria-label="Pivoter vers la droite"
        x-on:click="rotation = ((Number(rotation) || 0) + 90) % 360"
        style="{{ $buttonStyle }}"
    >
        <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <rect x="5" y="11" width="10" height="9" rx="1.5" />
            <path d="M12 7h4a4 4 0 0 1 4 4" />
            <path d="m17 4 3 3-3 3" />
        </svg>
    </button>
    <span style="font-size: 12px; opacity: 0.7;" x-text="(Number(rotation) || 0) + '°'"></span>
</div>
