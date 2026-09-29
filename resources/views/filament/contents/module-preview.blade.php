<div @class(['module-preview', 'module-preview--divided' => $divided ?? false])>
    <div class="module-preview__inner">
        <div class="module-preview__panel" style="aspect-ratio: {{ $width }} / {{ $height }};">
            {!! $svg !!}
        </div>
        <p class="module-preview__caption">{{ $caption }}</p>
    </div>
</div>

<style>
    .module-preview {
        width: 100%;
        min-width: 0;
    }

    .module-preview--divided {
        border-top: 1px solid rgb(229 231 235);
        padding-top: 1.5rem;
    }

    .dark .module-preview--divided {
        border-color: rgb(255 255 255 / 0.1);
    }

    .module-preview__panel {
        width: 100%;
        flex-shrink: 0;
        /* empêche l'écrasement du ratio */
        overflow: hidden;
        border-radius: 0.25rem;
        background: #000;
        line-height: 0;
    }

    .module-preview__panel>svg {
        display: block;
        width: 100%;
        height: 100%;
        image-rendering: pixelated;
    }

    .module-preview__caption {
        margin-top: 0.5rem;
        font-size: 0.75rem;
        color: rgb(107 114 128);
    }

    @media (min-width: 1024px) {
        .module-preview--divided {
            align-self: stretch;
            border-top: 0;
            padding-top: 0;
            border-inline-start: 1px solid rgb(229 231 235);
            padding-inline-start: 1.5rem;
        }

        .dark .module-preview--divided {
            border-color: rgb(255 255 255 / 0.1);
        }

        .module-preview--divided .module-preview__inner {
            position: sticky;
            top: 1rem;
        }
    }
</style>
