{{-- Same markup as the counter of a Filament sidebar item (components/sidebar/item.blade.php). --}}
<span
    x-show="$store.sidebar.isOpen"
    x-transition:enter="fi-transition-enter"
    x-transition:enter-start="fi-transition-enter-start"
    x-transition:enter-end="fi-transition-enter-end"
    class="fi-sidebar-item-badge-ctn"
>
    <x-filament::badge :color="$color" :tooltip="$tooltip">
        {{ $badge }}
    </x-filament::badge>
</span>
