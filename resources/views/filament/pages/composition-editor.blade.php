<x-filament-panels::page>
    <script>
        window.compositionEditor = function(initial) {
            return {
                id: initial.id,
                name: initial.name,
                widgets: initial.widgets,
                sizes: initial.sizes,
                modules: initial.modules,
                target: Math.max(0, initial.sizes.findIndex(s => s.width === initial.refWidth && s.height === initial
                    .refHeight)),
                selected: null,
                svg: '',
                busy: false,
                pending: false,
                drag: null,
                showGrid: true,
                limits: {},
                cell: 10,
                // Undo: the widgets as they were before each change; redo: the changes undone.
                history: [],
                future: [],
                lastTag: null,
                lastTagAt: 0,
                savedState: '',
                saving: false,

                get size() {
                    return this.sizes[this.target];
                },
                // One line per pixel boundary, so each square of the grid is one pixel of the panel.
                get gridSvg() {
                    const {
                        width: W,
                        height: H
                    } = this.size;
                    let d = '';
                    for (let x = 1; x < W; x++) d += `M${x} 0V${H}`;
                    for (let y = 1; y < H; y++) d += `M0 ${y}H${W}`;
                    return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${W} ${H}" preserveAspectRatio="none" width="100%" height="100%"><path d="${d}" fill="none" stroke="#ffffff" stroke-opacity=".3" stroke-width="1" vector-effect="non-scaling-stroke"/></svg>`;
                },
                get sel() {
                    return this.widgets.find(w => w.id === this.selected) || null;
                },
                // Topmost first, as in the layers of a drawing program.
                get layers() {
                    return [...this.widgets].reverse();
                },
                get dirty() {
                    return this.snapshot() !== this.savedState;
                },
                snapshot() {
                    return JSON.stringify({
                        name: this.name,
                        width: this.size.width,
                        height: this.size.height,
                        widgets: this.widgets
                    });
                },

                init() {
                    const measure = () => {
                        if (this.$refs.stage) this.cell = this.$refs.stage.clientWidth / this.size.width;
                    };
                    this.$nextTick(() => {
                        measure();
                        if (this.$refs.stage) new ResizeObserver(measure).observe(this.$refs.stage);
                    });
                    this.$watch('target', () => this.$nextTick(measure));
                    this.widgets.filter(w => w.kind === 'module').forEach(w => {
                        w.params = {
                            ...this.defaultsOf(w.module),
                            ...(w.params || {})
                        };
                        this.loadLimits(w);
                    });
                    this.savedState = this.snapshot();
                    window.addEventListener('beforeunload', event => {
                        if (!this.dirty) return;
                        event.preventDefault();
                        event.returnValue = '';
                    });
                    this.refresh();
                    this.$watch('target', () => this.refresh());
                },

                // Called before a change. Changes with the same tag in a row (typing, nudging) are undone in one step.
                checkpoint(tag = null) {
                    const now = Date.now();
                    if (tag !== null && tag === this.lastTag && now - this.lastTagAt < 1000) {
                        this.lastTagAt = now;
                        return;
                    }
                    this.lastTag = tag;
                    this.lastTagAt = now;
                    this.history.push(JSON.stringify(this.widgets));
                    if (this.history.length > 100) this.history.shift();
                    this.future = [];
                },
                undo() {
                    if (!this.history.length) return;
                    this.future.push(JSON.stringify(this.widgets));
                    this.restore(this.history.pop());
                },
                redo() {
                    if (!this.future.length) return;
                    this.history.push(JSON.stringify(this.widgets));
                    this.restore(this.future.pop());
                },
                restore(json) {
                    this.widgets = JSON.parse(json);
                    this.lastTag = null;
                    if (!this.sel) this.selected = null;
                    this.widgets.filter(w => w.kind === 'module').forEach(w => this.loadLimits(w));
                    this.refresh();
                },

                px(widget) {
                    const {
                        width: W,
                        height: H
                    } = this.size;
                    const x = Math.round(widget.x * W),
                        y = Math.round(widget.y * H);
                    return {
                        x,
                        y,
                        w: Math.max(1, Math.min(W - x, Math.round(widget.w * W))),
                        h: Math.max(1, Math.min(H - y, Math.round(widget.h * H)))
                    };
                },
                // Smallest rectangle that keeps a widget readable.
                minOf(widget) {
                    if (widget.kind === 'module') return this.limits[widget.id] || {
                        w: 1,
                        h: 1
                    };
                    if (widget.kind === 'text') return {
                        w: Math.max(1, (widget.text || '').length * 6),
                        h: 8
                    };
                    return {
                        w: 1,
                        h: 1
                    };
                },
                defaultsOf(module) {
                    return JSON.parse(JSON.stringify((this.modules.find(m => m.key === module) || {}).defaults || {}));
                },
                fieldsOf(widget) {
                    return (this.modules.find(m => m.key === widget.module) || {}).fields || [];
                },
                async loadLimits(widget) {
                    const size = await this.$wire.moduleSize(widget.module, JSON.parse(JSON.stringify(widget
                        .params)));
                    this.limits[widget.id] = {
                        w: size.minW,
                        h: size.minH
                    };
                    return size;
                },
                // A setting changed: the module may now draw something of another size.
                async setParam(key, value) {
                    const widget = this.sel;
                    if (!widget) return;
                    this.checkpoint(`param:${widget.id}:${key}`);
                    const before = this.limits[widget.id],
                        rect = this.px(widget);
                    const wasFramed = before && rect.w === before.w && rect.h === before.h;
                    widget.params[key] = value;
                    const size = await this.loadLimits(widget);
                    const {
                        width: W,
                        height: H
                    } = this.size;
                    const w = wasFramed ? Math.min(W, size.w) : rect.w;
                    const h = wasFramed ? Math.min(H, size.h) : rect.h;
                    // Keep the same center; setPx enforces the new minimum.
                    this.setPx(widget, {
                        x: rect.x + (rect.w - w) / 2,
                        y: rect.y + (rect.h - h) / 2,
                        w,
                        h
                    });
                    this.refresh();
                },
                uploading: false,
                // The picture goes to the server, which stores it and answers with its path.
                uploadFile(key, event) {
                    const input = event.target,
                        file = input.files[0];
                    if (!file) return;
                    this.uploading = true;
                    this.$wire.upload('imageUpload', file, async () => {
                        const path = await this.$wire.storeImage();
                        this.uploading = false;
                        input.value = '';
                        if (path) await this.setParam(key, path);
                    }, () => {
                        this.uploading = false;
                        input.value = '';
                    });
                },
                toggleParam(key, option) {
                    const current = Array.isArray(this.sel.params[key]) ? [...this.sel.params[key]] : [];
                    const at = current.indexOf(option);
                    at === -1 ? current.push(option) : current.splice(at, 1);
                    this.setParam(key, current);
                },
                setPx(widget, r) {
                    const {
                        width: W,
                        height: H
                    } = this.size;
                    const min = this.minOf(widget);
                    const x = Math.max(0, Math.min(W - 1, Math.round(r.x)));
                    const y = Math.max(0, Math.min(H - 1, Math.round(r.y)));
                    const w = Math.max(Math.min(W - x, min.w), Math.min(W - x, Math.round(r.w)));
                    const h = Math.max(Math.min(H - y, min.h), Math.min(H - y, Math.round(r.h)));
                    Object.assign(widget, {
                        x: x / W,
                        y: y / H,
                        w: w / W,
                        h: h / H
                    });
                },
                boxStyle(widget) {
                    const r = this.px(widget),
                        {
                            width: W,
                            height: H
                        } = this.size;
                    return `left:${r.x / W * 100}%;top:${r.y / H * 100}%;width:${r.w / W * 100}%;height:${r.h / H * 100}%;`;
                },
                label(widget) {
                    if (widget.kind === 'module') return (this.modules.find(m => m.key === widget.module) || {})
                        .label || widget.module;
                    return widget.kind === 'text' ? (widget.text || @js(__('Texte'))) : @js(__('Rectangle'));
                },

                async add(kind, module = null) {
                    this.checkpoint();
                    const widget = {
                        id: 'w' + Math.random().toString(36).slice(2, 9),
                        kind,
                        module,
                        text: kind === 'text' ? 'TEXTE' : '',
                        color: kind === 'rectangle' ? '#2563EB' : '#FFFFFF',
                        size: 8,
                        align: 'center',
                        x: 0.1,
                        y: 0.1,
                        w: 0.4,
                        h: 0.3,
                    };
                    if (kind === 'module') {
                        // Frame exactly what the module draws, centered on the canvas.
                        widget.params = this.defaultsOf(module);
                        const natural = await this.loadLimits(widget);
                        const {
                            width: W,
                            height: H
                        } = this.size;
                        const w = Math.min(W, natural.w),
                            h = Math.min(H, natural.h);
                        this.setPx(widget, {
                            x: Math.floor((W - w) / 2),
                            y: Math.floor((H - h) / 2),
                            w,
                            h
                        });
                    }
                    this.widgets.push(widget);
                    this.selected = widget.id;
                    this.refresh();
                },
                remove() {
                    if (!this.sel) return;
                    this.checkpoint();
                    this.widgets = this.widgets.filter(w => w.id !== this.selected);
                    this.selected = null;
                    this.refresh();
                },
                duplicate() {
                    if (!this.sel) return;
                    this.checkpoint();
                    const copy = {
                        ...JSON.parse(JSON.stringify(this.sel)),
                        id: 'w' + Math.random().toString(36).slice(2, 9)
                    };
                    copy.x = Math.min(0.9, copy.x + 1 / this.size.width * 2);
                    copy.y = Math.min(0.9, copy.y + 1 / this.size.height * 2);
                    this.widgets.push(copy);
                    this.selected = copy.id;
                    this.refresh();
                },
                layer(delta) {
                    const i = this.widgets.findIndex(w => w.id === this.selected),
                        j = i + delta;
                    if (i < 0 || j < 0 || j >= this.widgets.length) return;
                    this.checkpoint();
                    [this.widgets[i], this.widgets[j]] = [this.widgets[j], this.widgets[i]];
                    this.refresh();
                },
                field(key, value) {
                    this.checkpoint(`field:${this.selected}:${key}`);
                    this.sel[key] = value;
                    this.refresh();
                },
                numeric(key, value) {
                    this.checkpoint(`numeric:${this.selected}:${key}`);
                    const r = this.px(this.sel);
                    r[key] = parseInt(value || 0, 10);
                    this.setPx(this.sel, r);
                    this.refresh();
                },

                startDrag(event, widget, mode) {
                    // preventDefault below would keep the focus in a field and block the Delete key.
                    document.activeElement?.blur?.();
                    event.preventDefault();
                    event.stopPropagation();
                    this.selected = widget.id;
                    this.drag = {
                        mode,
                        startX: event.clientX,
                        startY: event.clientY,
                        origin: this.px(widget),
                        widget,
                        cell: this.$refs.stage.clientWidth / this.size.width,
                        before: JSON.stringify(this.widgets)
                    };
                    this.$refs.stage.setPointerCapture?.(event.pointerId);
                },
                onMove(event) {
                    const d = this.drag;
                    if (!d) return;
                    const dx = Math.round((event.clientX - d.startX) / d.cell),
                        dy = Math.round((event.clientY - d.startY) / d.cell);
                    const o = d.origin,
                        r = {
                            ...o
                        };
                    if (d.mode === 'move') {
                        r.x = o.x + dx;
                        r.y = o.y + dy;
                    }
                    if (d.mode.includes('e')) r.w = o.w + dx;
                    if (d.mode.includes('s')) r.h = o.h + dy;
                    const min = this.minOf(d.widget);
                    if (d.mode.includes('w')) {
                        r.w = Math.max(min.w, o.w - dx);
                        r.x = o.x + o.w - r.w;
                    }
                    if (d.mode.includes('n')) {
                        r.h = Math.max(min.h, o.h - dy);
                        r.y = o.y + o.h - r.h;
                    }
                    if (d.mode === 'move') {
                        r.x = Math.max(0, Math.min(this.size.width - o.w, r.x));
                        r.y = Math.max(0, Math.min(this.size.height - o.h, r.y));
                    }
                    this.setPx(d.widget, r);
                    this.refresh();
                },
                endDrag() {
                    if (this.drag && JSON.stringify(this.widgets) !== this.drag.before) {
                        this.history.push(this.drag.before);
                        this.future = [];
                        this.lastTag = null;
                    }
                    this.drag = null;
                },
                nudge(event) {
                    // A dialog is open (the delete confirmation…): its keys are its own, not the canvas's.
                    if (document.querySelector('.fi-modal-open')) return;
                    const mod = event.metaKey || event.ctrlKey;
                    const key = event.key.toLowerCase();
                    if (mod && key === 's') {
                        event.preventDefault();
                        this.save();
                        return;
                    }
                    // Only a field being typed in keeps the keys; a focused checkbox or color picker does not.
                    const t = event.target;
                    const typing = t.isContentEditable || t.tagName === 'TEXTAREA' || t.tagName === 'SELECT' ||
                        (t.tagName === 'INPUT' && !['checkbox', 'radio', 'color', 'range', 'button'].includes(t.type));
                    if (typing) return;
                    if (mod && (key === 'z' || key === 'y')) {
                        event.preventDefault();
                        key === 'y' || event.shiftKey ? this.redo() : this.undo();
                        return;
                    }
                    if (event.key === 'Escape') {
                        this.selected = null;
                        return;
                    }
                    if (!this.sel) return;
                    const step = {
                        ArrowLeft: [-1, 0],
                        ArrowRight: [1, 0],
                        ArrowUp: [0, -1],
                        ArrowDown: [0, 1]
                    } [event.key];
                    if (step) {
                        event.preventDefault();
                        this.checkpoint(`nudge:${this.selected}`);
                        const distance = event.shiftKey ? 8 : 1;
                        const r = this.px(this.sel);
                        r.x = Math.max(0, Math.min(this.size.width - r.w, r.x + step[0] * distance));
                        r.y = Math.max(0, Math.min(this.size.height - r.h, r.y + step[1] * distance));
                        this.setPx(this.sel, r);
                        this.refresh();
                    } else if (event.key === 'Delete' || event.key === 'Backspace') {
                        event.preventDefault();
                        this.remove();
                    }
                },

                async refresh() {
                    if (this.busy) {
                        this.pending = true;
                        return;
                    }
                    this.busy = true;
                    try {
                        this.svg = await this.$wire.preview(JSON.parse(JSON.stringify(this.widgets)), this.size
                            .width, this.size.height);
                    } finally {
                        this.busy = false;
                        if (this.pending) {
                            this.pending = false;
                            this.refresh();
                        }
                    }
                },
                async save() {
                    if (this.saving) return;
                    this.saving = true;
                    // What is being saved: a change made while the request runs keeps the editor "unsaved".
                    const state = this.snapshot();
                    try {
                        this.id = await this.$wire.save(this.id, this.name, this.size.width, this.size.height, JSON
                            .parse(JSON.stringify(this.widgets)));
                        this.savedState = state;
                        const url = new URL(window.location);
                        url.searchParams.set('composition', this.id);
                        history.replaceState(null, '', url);
                    } finally {
                        this.saving = false;
                    }
                },
            };
        };
    </script>

    <div x-data="compositionEditor(@js($editorState))" x-on:keydown.window="nudge($event)" x-on:pointermove.window="onMove($event)"
        x-on:pointerup.window="endDrag()" wire:ignore class="ce">
        {{-- What is being edited, apart from the tools --}}
        <div class="ce-card ce-span">
            <div class="ce-meta">
                <label class="ce-field">{{ __('Nom') }}
                    <x-filament::input.wrapper><x-filament::input type="text"
                            x-model="name" /></x-filament::input.wrapper>
                </label>
                <label class="ce-field">{{ __('Taille d’affichage') }}
                    <x-filament::input.wrapper>
                        <x-filament::input.select x-model.number="target">
                            <template x-for="(s, i) in sizes" :key="i">
                                <option :value="i" x-text="s.label"></option>
                            </template>
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </label>
            </div>
        </div>

        {{-- Top: what can be added, on one line from the start --}}
        <div class="ce-card ce-top">
            <span class="ce-title">{{ __('Éléments') }}</span>
            <div class="ce-list ce-chips">
                <button type="button" x-on:click="add('text')">{{ __('Texte libre') }}</button>
                <button type="button" x-on:click="add('rectangle')">{{ __('Rectangle') }}</button>
            </div>
            <span class="ce-title">{{ __('Modules') }}</span>
            <div class="ce-list ce-chips">
                <template x-for="m in modules" :key="m.key">
                    <button type="button" x-on:click="add('module', m.key)" x-text="m.label"></button>
                </template>
            </div>
        </div>

        {{-- Center: canvas --}}
        <div class="ce-card">
            {{-- The canvas toolbar, so saving never needs a scroll. Livewire would put back the disabled state it saw when a
                 preview request started over the one Alpine sets meanwhile: these buttons keep only Alpine's. --}}
            <div class="ce-actions ce-toolbar">
                <x-filament::button icon="heroicon-o-check" x-on:click="save()" x-bind:disabled="saving"
                    wire:loading.attr="data-loading">
                    <span x-text="saving ? @js(__('Enregistrement…')) : @js(__('Enregistrer'))">{{ __('Enregistrer') }}</span>
                </x-filament::button>
                <x-filament::button color="gray" icon="heroicon-o-arrow-uturn-left" x-on:click="undo()" wire:loading.attr="data-loading"
                    x-bind:disabled="!history.length" title="{{ __('Annuler (Ctrl/⌘ + Z)') }}">{{ __('Annuler') }}</x-filament::button>
                <x-filament::button color="gray" icon="heroicon-o-arrow-uturn-right" x-on:click="redo()" wire:loading.attr="data-loading"
                    x-bind:disabled="!future.length" title="{{ __('Rétablir (Ctrl/⌘ + Maj + Z)') }}">{{ __('Rétablir') }}</x-filament::button>
                <span class="ce-status" role="status">
                    <span class="ce-status-dirty" x-show="dirty">{{ __('Modifications non enregistrées') }}</span>
                    <span x-show="!dirty && id">{{ __('Enregistré') }}</span>
                </span>
                <label class="ce-inline ce-push"><input type="checkbox" class="fi-checkbox-input"
                        x-model="showGrid"> {{ __('Grille de pixels') }}</label>
            </div>

            <div class="ce-stage" x-ref="stage"
                :style="`aspect-ratio:${size.width}/${size.height};width:min(100%, max(280px, calc((100vh - 400px) * ${size.width / size.height})))`"
                x-on:pointerdown="selected = null; document.activeElement?.blur?.()">
                <div x-html="svg" class="ce-fill"></div>
                <div x-show="showGrid && cell >= 4" x-html="gridSvg" class="ce-grid"></div>
                <template x-for="w in widgets" :key="w.id">
                    <div class="ce-box" :class="{ sel: w.id === selected }" :style="boxStyle(w)" tabindex="0"
                        role="button" :aria-label="label(w)" :aria-pressed="w.id === selected"
                        x-on:focus="selected = w.id" x-on:pointerdown="startDrag($event, w, 'move')">
                        <span class="ce-label" x-text="label(w)"></span>
                        <template x-if="w.id === selected">
                            <div class="ce-fill">
                                <template
                                    x-for="h in [['nw','left:-5px;top:-5px;cursor:nwse-resize'],['n','left:calc(50% - 5px);top:-5px;cursor:ns-resize'],['ne','right:-5px;top:-5px;cursor:nesw-resize'],['e','right:-5px;top:calc(50% - 5px);cursor:ew-resize'],['se','right:-5px;bottom:-5px;cursor:nwse-resize'],['s','left:calc(50% - 5px);bottom:-5px;cursor:ns-resize'],['sw','left:-5px;bottom:-5px;cursor:nesw-resize'],['w','left:-5px;top:calc(50% - 5px);cursor:ew-resize']]"
                                    :key="h[0]">
                                    <span class="ce-h" :style="h[1]"
                                        x-on:pointerdown="startDrag($event, w, h[0])"></span>
                                </template>
                            </div>
                        </template>
                    </div>
                </template>
                <p class="ce-empty" x-show="widgets.length === 0">{{ __('Ajoutez un élément ou un module depuis la barre du haut.') }}</p>
            </div>

            <p class="ce-hint">{{ __('Glissez les éléments, tirez les poignées pour redimensionner.') }}
                <span class="ce-keys">{{ __('Clavier : Tab pour passer d’un élément à l’autre, flèches pour décaler d’un pixel (Maj : 8 pixels), Suppr pour retirer, Échap pour désélectionner, Ctrl/⌘ + Z pour annuler, Ctrl/⌘ + S pour enregistrer.') }}</span>
                {{ __('Les positions sont relatives : changez la taille d’affichage pour voir la composition s’adapter.') }}</p>
            <p class="ce-hint">{!! __('Pour diffuser une composition sur un panneau, :link de type « Composition » qui l’utilise.', [
                'link' => '<a class="underline" href="'.e(\App\Filament\Resources\Contents\ContentResource::getUrl('create')).'">'.e(__('créez un contenu')).'</a>',
            ]) !!}</p>
        </div>

        <div class="ce-side">
            {{-- Layers: the only way to reach an element hidden under another one --}}
            <div class="ce-card">
                <span class="ce-title">{{ __('Calques') }}</span>
                <p class="ce-hint" x-show="widgets.length === 0">{{ __('Aucun élément.') }}</p>
                <div class="ce-list">
                    <template x-for="w in layers" :key="w.id">
                        <button type="button" :class="{ on: w.id === selected }" :aria-pressed="w.id === selected"
                            x-on:click="selected = w.id" x-text="label(w)"></button>
                    </template>
                </div>
            </div>

            {{-- Right: properties --}}
            <div class="ce-card">
                <span class="ce-title">{{ __('Propriétés') }}</span>
                <p class="ce-hint" x-show="!sel">{{ __('Sélectionnez un élément sur le canevas ou dans les calques.') }}</p>
                <template x-if="sel">
                    <div class="ce-stack">
                        <template x-if="sel.kind === 'text'">
                            <div class="ce-stack">
                                <label class="ce-field">{{ __('Texte') }}
                                    <x-filament::input.wrapper><x-filament::input type="text" maxlength="60"
                                            x-bind:value="sel.text"
                                            x-on:input="field('text', $event.target.value)" /></x-filament::input.wrapper>
                                </label>
                                <label class="ce-field">{{ __('Taille') }}
                                    <x-filament::input.wrapper>
                                        <x-filament::input.select x-bind:value="sel.size"
                                            x-on:change="field('size', parseInt($event.target.value, 10))">
                                            <option value="8">{{ __('Normal') }}</option>
                                            <option value="16">× 2</option>
                                            <option value="24">× 3</option>
                                        </x-filament::input.select>
                                    </x-filament::input.wrapper>
                                </label>
                                <label class="ce-field">{{ __('Alignement') }}
                                    <x-filament::input.wrapper>
                                        <x-filament::input.select x-bind:value="sel.align"
                                            x-on:change="field('align', $event.target.value)">
                                            <option value="left">{{ __('Gauche') }}</option>
                                            <option value="center">{{ __('Centré') }}</option>
                                            <option value="right">{{ __('Droite') }}</option>
                                        </x-filament::input.select>
                                    </x-filament::input.wrapper>
                                </label>
                            </div>
                        </template>

                        <div class="ce-field" x-show="sel.kind !== 'module'">
                            <div class="ce-actions">
                                <input type="color" x-bind:value="sel.color.slice(0, 7)"
                                    x-on:input="field('color', $event.target.value + sel.color.slice(7))"
                                    class="ce-swatch" aria-label="{{ __('Choisir la couleur') }}">
                                <x-filament::input.wrapper class="ce-grow"><x-filament::input type="text"
                                        placeholder="{{ __('#RRGGBB ou #RRGGBBAA') }}" maxlength="9" aria-label="{{ __('Code couleur') }}"
                                        x-bind:value="sel.color.toUpperCase()"
                                        x-on:change="/^#[0-9A-Fa-f]{6}([0-9A-Fa-f]{2})?$/.test($event.target.value.trim())
                                        ? field('color', $event.target.value.trim())
                                        : $event.target.value = sel.color.toUpperCase()" /></x-filament::input.wrapper>
                            </div>
                            <span class="ce-hint">{{ __('Format #RRGGBB ou #RRGGBBAA.') }}</span>
                        </div>

                        <template x-if="sel.kind === 'module'">
                            <div class="ce-stack">
                                <span class="ce-title">{{ __('Réglages du module') }}</span>
                                <p class="ce-hint" x-show="fieldsOf(sel).length === 0">{{ __('Ce module n’a pas de réglage.') }}</p>
                                <template x-for="f in fieldsOf(sel)" :key="sel.id + f.key">
                                    <div class="ce-field">
                                        <span x-text="f.label" x-show="f.component !== 'toggle'"></span>

                                        <template x-if="f.component === 'select' && Array.isArray(f.default)">
                                            <div class="ce-stack-tight">
                                                <template x-for="(optionLabel, optionKey) in f.options"
                                                    :key="optionKey">
                                                    <label class="ce-inline">
                                                        <input type="checkbox" class="fi-checkbox-input"
                                                            :checked="(sel.params[f.key] || []).includes(optionKey)"
                                                            x-on:change="toggleParam(f.key, optionKey)">
                                                        <span x-text="optionLabel"></span>
                                                    </label>
                                                </template>
                                            </div>
                                        </template>

                                        <template x-if="f.component === 'select' && !Array.isArray(f.default)">
                                            <x-filament::input.wrapper>
                                                <x-filament::input.select
                                                    x-on:change="setParam(f.key, $event.target.value)">
                                                    <template x-for="(optionLabel, optionKey) in f.options"
                                                        :key="optionKey">
                                                        <option :value="optionKey"
                                                            :selected="String(sel.params[f.key]) === String(optionKey)"
                                                            x-text="optionLabel"></option>
                                                    </template>
                                                </x-filament::input.select>
                                            </x-filament::input.wrapper>
                                        </template>

                                        <template x-if="f.component === 'toggle'">
                                            <label class="ce-inline">
                                                <input type="checkbox" class="fi-checkbox-input"
                                                    :checked="!!sel.params[f.key]"
                                                    x-on:change="setParam(f.key, $event.target.checked)">
                                                <span x-text="f.label"></span>
                                            </label>
                                        </template>

                                        <template x-if="f.component === 'textarea'">
                                            <textarea class="ce-input" rows="3" :value="sel.params[f.key]"
                                                x-on:change="setParam(f.key, $event.target.value)"></textarea>
                                        </template>

                                        <template x-if="f.component === 'text'">
                                            <x-filament::input.wrapper><x-filament::input type="text"
                                                    x-bind:value="sel.params[f.key]"
                                                    x-on:change="setParam(f.key, $event.target.value)" /></x-filament::input.wrapper>
                                        </template>

                                        <template x-if="f.component === 'color'">
                                            <div class="ce-actions">
                                                <input type="color" class="ce-swatch" aria-label="{{ __('Choisir la couleur') }}"
                                                    :value="String(sel.params[f.key] || '#FFFFFF').slice(0, 7)"
                                                    x-on:change="setParam(f.key, $event.target.value.toUpperCase() + String(sel.params[f.key] || '').slice(7))">
                                                <x-filament::input.wrapper class="ce-grow"><x-filament::input
                                                        type="text" placeholder="#FFFFFF" maxlength="9"
                                                        x-bind:value="sel.params[f.key]"
                                                        x-on:change="setParam(f.key, $event.target.value)" /></x-filament::input.wrapper>
                                            </div>
                                        </template>

                                        <template x-if="f.component === 'file'">
                                            <div class="ce-stack">
                                                <span class="ce-hint ce-filename" x-show="sel.params[f.key]"
                                                    :title="(sel.params[f.key] || '').split('/').pop()"
                                                    x-text="(sel.params[f.key] || '').split('/').pop()"></span>
                                                <button type="button" class="ce-upload"
                                                    x-on:click.prevent="$el.nextElementSibling.click()">
                                                    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 16V4" /><path d="m7 9 5-5 5 5" /><path d="M5 20h14" /></svg>
                                                    <span x-text="sel.params[f.key] ? @js(__('Changer l’image')) : @js(__('Choisir une image'))"></span>
                                                </button>
                                                <input type="file" hidden accept="image/png,image/jpeg,image/gif,image/webp"
                                                    x-on:change="uploadFile(f.key, $event)">
                                                <span class="ce-hint" x-show="uploading">{{ __('Téléversement…') }}</span>
                                                <button type="button" class="ce-input" x-show="sel.params[f.key]"
                                                    x-on:click.prevent="setParam(f.key, null)">{{ __('Retirer l’image') }}</button>
                                            </div>
                                        </template>

                                        <template x-if="f.component === 'rotation'">
                                            <div class="ce-actions">
                                                <button type="button" class="ce-input ce-icon-button" title="{{ __('Pivoter vers la gauche') }}"
                                                    aria-label="{{ __('Pivoter vers la gauche') }}"
                                                    x-on:click.prevent="setParam(f.key, ((Number(sel.params[f.key]) || 0) + 270) % 360)">
                                                    <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="11" width="10" height="9" rx="1.5" /><path d="M12 7H8a4 4 0 0 0-4 4" /><path d="M7 4 4 7l3 3" /></svg>
                                                </button>
                                                <button type="button" class="ce-input ce-icon-button" title="{{ __('Pivoter vers la droite') }}"
                                                    aria-label="{{ __('Pivoter vers la droite') }}"
                                                    x-on:click.prevent="setParam(f.key, ((Number(sel.params[f.key]) || 0) + 90) % 360)">
                                                    <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="11" width="10" height="9" rx="1.5" /><path d="M12 7h4a4 4 0 0 1 4 4" /><path d="m17 4 3 3-3 3" /></svg>
                                                </button>
                                                <span class="ce-hint" x-text="(Number(sel.params[f.key]) || 0) + '°'"></span>
                                            </div>
                                        </template>

                                        <template x-if="f.component === 'number'">
                                            <x-filament::input.wrapper><x-filament::input type="number"
                                                    x-bind:min="f.min" x-bind:max="f.max" x-bind:step="f.step || 1"
                                                    x-bind:value="sel.params[f.key]"
                                                    x-on:change="setParam(f.key, $event.target.value === '' ? null : Number($event.target.value))" /></x-filament::input.wrapper>
                                        </template>

                                        <span class="ce-hint" x-show="f.helperText" x-text="f.helperText"></span>
                                    </div>
                                </template>
                            </div>
                        </template>

                        <span class="ce-title">{{ __('Position et taille (pixels)') }}</span>
                        <div class="ce-row">
                            <template x-for="k in ['x','y','w','h']" :key="k">
                                <label class="ce-field">
                                    <span x-text="{x:'X',y:'Y',w:@js(__('Largeur')),h:@js(__('Hauteur'))}[k]"></span>
                                    <x-filament::input.wrapper><x-filament::input type="number" min="0"
                                            x-bind:value="px(sel)[k]"
                                            x-on:change="numeric(k, $event.target.value)" /></x-filament::input.wrapper>
                                </label>
                            </template>
                        </div>

                        <div class="ce-row">
                            <x-filament::button size="sm" color="gray"
                                x-on:click="layer(1)">{{ __('Avancer') }}</x-filament::button>
                            <x-filament::button size="sm" color="gray"
                                x-on:click="layer(-1)">{{ __('Reculer') }}</x-filament::button>
                            <x-filament::button size="sm" color="gray"
                                x-on:click="duplicate()">{{ __('Dupliquer') }}</x-filament::button>
                            <x-filament::button size="sm" color="danger"
                                x-on:click="remove()">{{ __('Retirer') }}</x-filament::button>
                        </div>
                    </div>
                </template>
            </div>
        </div>
    </div>
</x-filament-panels::page>
