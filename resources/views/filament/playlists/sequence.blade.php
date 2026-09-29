@if ($frames === [])
    <p>Aucun contenu dans cette playlist.</p>
@else
    <div style="display: flex; flex-wrap: wrap; gap: 1rem; align-items: stretch;">
        @foreach ($frames as $frame)
            @include('filament.playlists.frame', ['frame' => $frame, 'scale' => 3, 'compact' => false])
        @endforeach
    </div>
@endif
