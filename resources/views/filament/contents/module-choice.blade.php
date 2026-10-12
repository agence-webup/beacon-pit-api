@php
    $cardMinWidth = max(200, (int) ($cardMinWidth ?? 240));
@endphp

<div
    class="grid gap-3"
    style="grid-template-columns: repeat(auto-fill, minmax(min(100%, {{ $cardMinWidth }}px), 1fr));"
>
    @foreach ($choices as $choice)
        @php
            $isSelected = $field->getState() === $choice['key'];
        @endphp
        <label @class([
            'm-0 flex min-w-0 cursor-pointer flex-col gap-2 rounded-xl border-2 p-3 transition-colors has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-primary-500 has-[:focus-visible]:ring-offset-2 dark:has-[:focus-visible]:ring-offset-gray-900',
            'border-primary-500 bg-primary-50 dark:bg-primary-500/10' => $isSelected,
            'border-gray-200 hover:border-gray-300 dark:border-white/10 dark:hover:border-white/25' => ! $isSelected,
        ])>
            <input
                type="radio"
                value="{{ $choice['key'] }}"
                wire:model.live="{{ $field->getStatePath() }}"
                class="fi-radio-input m-0"
            />
            @if ($choice['svg'])
                <div class="aspect-[2/1] w-full max-w-32 overflow-hidden rounded bg-black leading-none">
                    {!! $choice['svg'] !!}
                </div>
            @endif
            <span>
                <strong class="block">{{ $choice['label'] }}</strong>
                <span class="mt-1 block text-xs text-gray-600 dark:text-gray-400">{{ $choice['description'] }}</span>
            </span>
        </label>
    @endforeach
</div>
