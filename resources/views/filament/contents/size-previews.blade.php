<div class="flex flex-col gap-6">
    @foreach ($previews as $preview)
        @include('filament.contents.module-preview', [
            'svg' => $preview['svg'],
            'caption' => $preview['caption'],
            'width' => $preview['width'],
            'height' => $preview['height'],
        ])
    @endforeach
</div>
