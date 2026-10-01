<x-filament-widgets::widget wire:poll.10s>
    @if ($total === 0)
        <x-filament::section
            icon="heroicon-o-information-circle"
            icon-color="gray"
            heading="Aucun panneau configuré"
            description="Créez un display pour commencer à diffuser."
        />
    @elseif ($offline->isEmpty())
        <x-filament::section
            icon="heroicon-o-check-circle"
            icon-color="success"
            heading="Tous les panneaux sont en ligne"
            :description="$total.' panneau'.($total > 1 ? 'x' : '').' actif'.($total > 1 ? 's' : '')"
        />
    @else
        <x-filament::section
            icon="heroicon-o-exclamation-triangle"
            icon-color="danger"
            :heading="$offline->count() === 1 ? '1 panneau est hors ligne' : $offline->count().' panneaux sont hors ligne'"
        >
            <ul class="space-y-1 text-sm">
                @foreach ($offline as $display)
                    <li>
                        <strong>{{ $display->name }}</strong>
                        ({{ $display->identifier }}) —
                        {{ $display->last_seen_at === null ? 'jamais connecté' : 'dernière activité '.$display->last_seen_at->diffForHumans() }}
                    </li>
                @endforeach
            </ul>
        </x-filament::section>
    @endif
</x-filament-widgets::widget>
