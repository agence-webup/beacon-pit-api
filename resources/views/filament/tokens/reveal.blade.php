@php
    $reveal = session()->pull('token_reveal');
@endphp

<div
    x-data="{
        title: @js($reveal['title'] ?? ''),
        token: @js($reveal['token'] ?? ''),
        copied: false,
        show() {
            this.copied = false
            this.$nextTick(() => this.$dispatch('open-modal', { id: 'token-reveal' }))
        },
        async copy() {
            try {
                await navigator.clipboard.writeText(this.token)
                this.copied = true
            } catch (error) {
                const range = document.createRange()
                range.selectNodeContents(this.$refs.token)
                window.getSelection().removeAllRanges()
                window.getSelection().addRange(range)
            }
        },
    }"
    x-init="if (token) show()"
    x-on:token-generated.window="title = $event.detail.title; token = $event.detail.token; show()"
>
    <x-filament::modal
        id="token-reveal"
        width="2xl"
        alignment="center"
        icon="heroicon-o-key"
        icon-color="success"
        :close-button="false"
        :close-by-clicking-away="false"
        :close-by-escaping="false"
    >
        <x-slot name="heading">
            <span x-text="title"></span>
        </x-slot>

        <x-slot name="description">
            Copiez cette clé maintenant : elle ne sera plus jamais affichée.
        </x-slot>

        <div style="display: flex; flex-direction: column; align-items: center; gap: 1rem; width: 100%;">
            <code
                x-ref="token"
                x-text="token"
                style="display: block; width: 100%; box-sizing: border-box; padding: 1rem; text-align: center; word-break: break-all; user-select: all; font-size: 1.125rem; font-weight: 600; border-radius: 0.5rem; background: rgb(128 128 128 / 0.15);"
            ></code>

            <x-filament::button type="button" icon="heroicon-o-clipboard-document" x-on:click="copy()">
                <span x-text="copied ? 'Clé copiée !' : 'Copier la clé'"></span>
            </x-filament::button>
        </div>

        <x-slot name="footer">
            <div style="display: flex; justify-content: center; width: 100%;">
                <x-filament::button type="button" color="gray" x-on:click="token = ''; $dispatch('close-modal', { id: 'token-reveal' })">
                    J’ai copié la clé, fermer
                </x-filament::button>
            </div>
        </x-slot>
    </x-filament::modal>
</div>
