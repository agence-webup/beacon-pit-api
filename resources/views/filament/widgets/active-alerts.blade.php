{{-- The table only polls while it has rows, so the widget polls itself: it must notice a first alert. Hidden while there is none. --}}
<x-filament-widgets::widget class="fi-wi-table" wire:poll.10s @class(['hidden' => ! $this->hasActiveAlerts()])>
    {{ $this->table }}
</x-filament-widgets::widget>
