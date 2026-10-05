<div style="display: flex; flex-direction: column; gap: 1.5rem;">
    @foreach ($previews as $preview)
        @include('filament.contents.module-preview', [
            'svg' => $preview['svg'],
            'caption' => $preview['caption'],
            'width' => $preview['width'],
            'height' => $preview['height'],
        ])
    @endforeach
</div>
