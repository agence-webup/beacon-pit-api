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
            {{ __('Copiez cette clé maintenant : elle ne sera plus jamais affichée.') }}
        </x-slot>

        <div class="flex w-full flex-col items-center gap-4">
            <code
                x-ref="token"
                x-text="token"
                class="box-border block w-full select-all break-all rounded-lg bg-gray-500/15 p-4 text-center text-lg font-semibold"
            ></code>

            <x-filament::button type="button" icon="heroicon-o-clipboard-document" x-on:click="copy()">
                <span x-text="copied ? @js(__('Clé copiée !')) : @js(__('Copier la clé'))"></span>
            </x-filament::button>
        </div>

        <x-slot name="footer">
            <div class="flex w-full justify-center">
                <x-filament::button type="button" color="gray" x-on:click="token = ''; $dispatch('close-modal', { id: 'token-reveal' })">
                    {{ __('J’ai copié la clé, fermer') }}
                </x-filament::button>
            </div>
        </x-slot>
    </x-filament::modal>
</div>
