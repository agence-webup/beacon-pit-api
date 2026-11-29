@if ($frames === [])
    <p>{{ __('Aucun contenu dans cette playlist.') }}</p>
@else
    <div class="flex flex-wrap items-stretch gap-4">
        @foreach ($frames as $frame)
            @include('filament.playlists.frame', ['frame' => $frame, 'scale' => 3, 'compact' => false])
        @endforeach
    </div>
@endif
