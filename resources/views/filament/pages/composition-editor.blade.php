<x-filament-panels::page>
    <style>
        .ce {
            display: grid;
            grid-template-columns: minmax(0, 1fr) 260px;
            gap: 1rem;
            align-items: start;
        }

        .ce-card.ce-top {
            grid-column: 1 / -1;
            flex-direction: column;
            flex-wrap: wrap;
            align-items: start;
            justify-content: flex-start;
            gap: .25rem .5rem;
            padding: .35rem .6rem;
        }

        .ce-top .ce-title {
            margin: 0;
        }

        .ce-chips {
            display: flex;
            flex-direction: row;
            flex-wrap: wrap;
            gap: .25rem;
        }

        .ce-list.ce-chips button {
            width: auto;
            border: 1px solid rgba(128, 128, 128, .3);
            padding: .15rem .5rem;
            font-size: .8rem;
        }

        @media (max-width: 1024px) {
            .ce {
                grid-template-columns: 1fr;
            }
        }

        .ce-card {
            border: 1px solid rgba(128, 128, 128, .3);
            border-radius: .75rem;
            padding: .75rem;
            display: flex;
            flex-direction: column;
            gap: .5rem;
        }

        .ce-title {
            font-size: .75rem;
            font-weight: 600;
            text-transform: uppercase;
            opacity: .6;
        }

        .ce-stage {
            position: relative;
            background: #000;
            border-radius: .5rem;
            width: 100%;
            user-select: none;
            touch-action: none;
            overflow: hidden;
        }

        .ce-stage svg {
            position: absolute;
            inset: 0;
            width: 100%;
            height: 100%;
            pointer-events: none;
        }

        .ce-grid {
            position: absolute;
            inset: 0;
            pointer-events: none;
        }

        .ce-box {
            position: absolute;
            border: 1px dashed rgba(255, 255, 255, .55);
            cursor: move;
            box-sizing: border-box;
        }

        .ce-box.sel {
            border: 2px solid #f59e0b;
            background: rgba(245, 158, 11, .12);
        }

        .ce-label {
            position: absolute;
            top: 0;
            left: 0;
            font-size: 9px;
            line-height: 1;
            padding: 1px 3px;
            background: rgba(0, 0, 0, .7);
            color: #fff;
            pointer-events: none;
            white-space: nowrap;
        }

        .ce-h {
            position: absolute;
            width: 10px;
            height: 10px;
            background: #f59e0b;
            border: 1px solid #000;
            box-sizing: border-box;
        }

        .ce-row {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: .5rem;
        }

        .ce-list button {
            width: 100%;
            text-align: left;
            padding: .35rem .5rem;
            border-radius: .4rem;
            font-size: .85rem;
        }

        .ce-list button:hover,
        .ce-list button.on {
            background: rgba(245, 158, 11, .18);
        }

        .ce-field {
            display: flex;
            flex-direction: column;
            gap: .15rem;
            font-size: .75rem;
        }

        .ce-input {
            width: 100%;
            padding: .35rem .5rem;
            border: 1px solid rgba(128, 128, 128, .5);
            border-radius: .4rem;
            background: transparent;
            color: inherit;
            font-size: .85rem;
        }

        .ce-input:focus {
            outline: none;
            border-color: #f59e0b;
            box-shadow: 0 0 0 1px #f59e0b;
        }

        select.ce-input option {
            color: #111;
        }

        .ce-upload {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: .5rem;
            width: 100%;
            padding: .75rem .5rem;
            border: 2px dashed #f59e0b;
            border-radius: .5rem;
            background: rgba(245, 158, 11, .12);
            color: inherit;
            font-size: .85rem;
            font-weight: 600;
            cursor: pointer;
        }

        .ce-upload:hover {
            background: rgba(245, 158, 11, .25);
        }

        .ce-hint {
            font-size: .75rem;
            opacity: .6;
        }
    </style>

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
                    this.refresh();
                    this.$watch('target', () => this.refresh());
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
                    return widget.kind === 'text' ? (widget.text || 'Texte') : 'Rectangle';
                },

                async add(kind, module = null) {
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
                    this.widgets = this.widgets.filter(w => w.id !== this.selected);
                    this.selected = null;
                    this.refresh();
                },
                duplicate() {
                    if (!this.sel) return;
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
                    [this.widgets[i], this.widgets[j]] = [this.widgets[j], this.widgets[i]];
                    this.refresh();
                },
                field(key, value) {
                    this.sel[key] = value;
                    this.refresh();
                },
                numeric(key, value) {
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
                        cell: this.$refs.stage.clientWidth / this.size.width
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
                    this.drag = null;
                },
                nudge(event) {
                    if (!this.sel) return;
                    // Only a field being typed in keeps the keys; a focused checkbox or color picker does not.
                    const t = event.target;
                    const typing = t.isContentEditable || t.tagName === 'TEXTAREA' || t.tagName === 'SELECT' ||
                        (t.tagName === 'INPUT' && !['checkbox', 'radio', 'color', 'range', 'button'].includes(t.type));
                    if (typing) return;
                    const step = {
                        ArrowLeft: [-1, 0],
                        ArrowRight: [1, 0],
                        ArrowUp: [0, -1],
                        ArrowDown: [0, 1]
                    } [event.key];
                    if (step) {
                        event.preventDefault();
                        const r = this.px(this.sel);
                        r.x = Math.max(0, Math.min(this.size.width - r.w, r.x + step[0]));
                        r.y = Math.max(0, Math.min(this.size.height - r.h, r.y + step[1]));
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
                    this.id = await this.$wire.save(this.id, this.name, this.size.width, this.size.height, JSON
                        .parse(JSON.stringify(this.widgets)));
                    const url = new URL(window.location);
                    url.searchParams.set('composition', this.id);
                    history.replaceState(null, '', url);
                },
            };
        };
    </script>

    <div x-data="compositionEditor(@js($editorState))" x-on:keydown.window="nudge($event)" x-on:pointermove.window="onMove($event)"
        x-on:pointerup.window="endDrag()" wire:ignore class="ce">
        {{-- Top: what can be added, on one line from the start --}}
        <div class="ce-card ce-top">
            <span class="ce-title">Éléments</span>
            <div class="ce-list ce-chips">
                <button type="button" x-on:click="add('text')">Texte</button>
                <button type="button" x-on:click="add('rectangle')">Rectangle</button>
            </div>
            <span class="ce-title">Modules</span>
            <div class="ce-list ce-chips">
                <template x-for="m in modules" :key="m.key">
                    <button type="button" x-on:click="add('module', m.key)" x-text="m.label"></button>
                </template>
            </div>
        </div>

        {{-- Center: canvas --}}
        <div class="ce-card">
            <div class="ce-row">
                <label class="ce-field">Nom
                    <x-filament::input.wrapper><x-filament::input type="text"
                            x-model="name" /></x-filament::input.wrapper>
                </label>
                <label class="ce-field">Taille d’affichage
                    <x-filament::input.wrapper>
                        <x-filament::input.select x-model.number="target">
                            <template x-for="(s, i) in sizes" :key="i">
                                <option :value="i" x-text="s.label"></option>
                            </template>
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </label>
            </div>

            <div class="ce-stage" x-ref="stage"
                :style="`aspect-ratio:${size.width}/${size.height};width:min(100%, max(280px, calc((100vh - 400px) * ${size.width / size.height})));margin:0 auto`"
                x-on:pointerdown="selected = null; document.activeElement?.blur?.()">
                <div x-html="svg" style="position:absolute;inset:0;"></div>
                <div x-show="showGrid && cell >= 4" x-html="gridSvg" class="ce-grid"></div>
                <template x-for="w in widgets" :key="w.id">
                    <div class="ce-box" :class="{ sel: w.id === selected }" :style="boxStyle(w)"
                        x-on:pointerdown="startDrag($event, w, 'move')">
                        <span class="ce-label" x-text="label(w)"></span>
                        <template x-if="w.id === selected">
                            <div style="position:absolute;inset:0;">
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
            </div>

            <div style="display:flex;gap:.5rem;align-items:center;flex-wrap:wrap;">
                <x-filament::button x-on:click="save()">Enregistrer</x-filament::button>
                @if ($editorState['id'])
                    <x-filament::button color="danger" outlined wire:click="deleteComposition({{ $editorState['id'] }})"
                        wire:confirm="Supprimer cette composition ?">Supprimer</x-filament::button>
                @endif
                <label style="font-size:.85rem;display:flex;gap:.35rem;align-items:center;"><input type="checkbox"
                        x-model="showGrid"> Grille de pixels</label>
            </div>
            <p class="ce-hint">Glissez les éléments, tirez les poignées pour redimensionner, flèches du clavier pour
                décaler d’un pixel, Suppr pour retirer. Les positions sont relatives : changez la taille d’affichage
                pour voir la composition s’adapter. Rien n’est envoyé au panneau pour l’instant.</p>
        </div>

        {{-- Right: properties --}}
        <div class="ce-card">
            <span class="ce-title">Propriétés</span>
            <p class="ce-hint" x-show="!sel">Sélectionnez un élément.</p>
            <template x-if="sel">
                <div style="display:flex;flex-direction:column;gap:.5rem;">
                    <strong x-text="label(sel)"></strong>

                    <template x-if="sel.kind === 'text'">
                        <div style="display:flex;flex-direction:column;gap:.5rem;">
                            <label class="ce-field">Texte
                                <x-filament::input.wrapper><x-filament::input type="text" maxlength="60"
                                        x-bind:value="sel.text"
                                        x-on:input="field('text', $event.target.value)" /></x-filament::input.wrapper>
                            </label>
                            <label class="ce-field">Taille
                                <x-filament::input.wrapper>
                                    <x-filament::input.select x-bind:value="sel.size"
                                        x-on:change="field('size', parseInt($event.target.value, 10))">
                                        <option value="8">Normal</option>
                                        <option value="16">× 2</option>
                                        <option value="24">× 3</option>
                                    </x-filament::input.select>
                                </x-filament::input.wrapper>
                            </label>
                            <label class="ce-field">Alignement
                                <x-filament::input.wrapper>
                                    <x-filament::input.select x-bind:value="sel.align"
                                        x-on:change="field('align', $event.target.value)">
                                        <option value="left">Gauche</option>
                                        <option value="center">Centré</option>
                                        <option value="right">Droite</option>
                                    </x-filament::input.select>
                                </x-filament::input.wrapper>
                            </label>
                        </div>
                    </template>

                    <label class="ce-field" x-show="sel.kind !== 'module'">Couleur
                        <div style="display:flex;gap:.5rem;align-items:center;">
                            <input type="color" x-bind:value="sel.color.slice(0, 7)"
                                x-on:input="field('color', $event.target.value + sel.color.slice(7))"
                                style="width:2.5rem;height:2rem;flex:none;">
                            <input type="text" class="ce-input" placeholder="#RRGGBB ou #RRGGBBAA" maxlength="9"
                                x-bind:value="sel.color.toUpperCase()"
                                x-on:change="/^#[0-9A-Fa-f]{6}([0-9A-Fa-f]{2})?$/.test($event.target.value.trim())
                                    ? field('color', $event.target.value.trim())
                                    : $event.target.value = sel.color.toUpperCase()">
                        </div>
                        <span class="ce-hint">Les 2 derniers chiffres (optionnels) règlent la transparence : FF opaque, 80 moitié, 00 invisible.</span>
                    </label>

                    <template x-if="sel.kind === 'module'">
                        <div style="display:flex;flex-direction:column;gap:.5rem;">
                            <span class="ce-title">Réglages du module</span>
                            <p class="ce-hint" x-show="fieldsOf(sel).length === 0">Ce module n’a pas de réglage.</p>
                            <template x-for="f in fieldsOf(sel)" :key="sel.id + f.key">
                                <div class="ce-field">
                                    <span x-text="f.label"></span>

                                    <template x-if="f.component === 'select' && Array.isArray(f.default)">
                                        <div style="display:flex;flex-direction:column;gap:.15rem;">
                                            <template x-for="(optionLabel, optionKey) in f.options"
                                                :key="optionKey">
                                                <span style="display:flex;gap:.35rem;align-items:center;">
                                                    <input type="checkbox"
                                                        :checked="(sel.params[f.key] || []).includes(optionKey)"
                                                        x-on:change="toggleParam(f.key, optionKey)">
                                                    <span x-text="optionLabel"></span>
                                                </span>
                                            </template>
                                        </div>
                                    </template>

                                    <template x-if="f.component === 'select' && !Array.isArray(f.default)">
                                        <select class="ce-input" x-on:change="setParam(f.key, $event.target.value)">
                                            <template x-for="(optionLabel, optionKey) in f.options"
                                                :key="optionKey">
                                                <option :value="optionKey"
                                                    :selected="String(sel.params[f.key]) === String(optionKey)"
                                                    x-text="optionLabel"></option>
                                            </template>
                                        </select>
                                    </template>

                                    <template x-if="f.component === 'toggle'">
                                        <input type="checkbox" :checked="!!sel.params[f.key]"
                                            x-on:change="setParam(f.key, $event.target.checked)">
                                    </template>

                                    <template x-if="f.component === 'textarea'">
                                        <textarea class="ce-input" rows="3" :value="sel.params[f.key]"
                                            x-on:change="setParam(f.key, $event.target.value)"></textarea>
                                    </template>

                                    <template x-if="['text', 'color'].includes(f.component)">
                                        <input type="text" class="ce-input"
                                            :placeholder="f.component === 'color' ? '#FFFFFF' : ''"
                                            :value="sel.params[f.key]"
                                            x-on:change="setParam(f.key, $event.target.value)">
                                    </template>

                                    <template x-if="f.component === 'file'">
                                        <div style="display:flex;flex-direction:column;gap:.35rem;min-width:0;">
                                            <span class="ce-hint" x-show="sel.params[f.key]"
                                                style="display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"
                                                :title="(sel.params[f.key] || '').split('/').pop()"
                                                x-text="(sel.params[f.key] || '').split('/').pop()"></span>
                                            <button type="button" class="ce-upload"
                                                x-on:click.prevent="$el.nextElementSibling.click()">
                                                <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 16V4" /><path d="m7 9 5-5 5 5" /><path d="M5 20h14" /></svg>
                                                <span x-text="sel.params[f.key] ? 'Changer l’image' : 'Choisir une image'"></span>
                                            </button>
                                            <input type="file" hidden accept="image/png,image/jpeg,image/gif,image/webp"
                                                x-on:change="uploadFile(f.key, $event)">
                                            <span class="ce-hint" x-show="uploading">Téléversement…</span>
                                            <button type="button" class="ce-input" x-show="sel.params[f.key]"
                                                x-on:click.prevent="setParam(f.key, null)">Retirer l’image</button>
                                        </div>
                                    </template>

                                    <template x-if="f.component === 'rotation'">
                                        <div style="display:flex;align-items:center;gap:.5rem;">
                                            <button type="button" class="ce-input" title="Pivoter vers la gauche"
                                                aria-label="Pivoter vers la gauche" style="width:2.5rem;height:2.5rem;padding:0;display:inline-flex;align-items:center;justify-content:center;"
                                                x-on:click.prevent="setParam(f.key, ((Number(sel.params[f.key]) || 0) + 270) % 360)">
                                                <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="11" width="10" height="9" rx="1.5" /><path d="M12 7H8a4 4 0 0 0-4 4" /><path d="M7 4 4 7l3 3" /></svg>
                                            </button>
                                            <button type="button" class="ce-input" title="Pivoter vers la droite"
                                                aria-label="Pivoter vers la droite" style="width:2.5rem;height:2.5rem;padding:0;display:inline-flex;align-items:center;justify-content:center;"
                                                x-on:click.prevent="setParam(f.key, ((Number(sel.params[f.key]) || 0) + 90) % 360)">
                                                <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="11" width="10" height="9" rx="1.5" /><path d="M12 7h4a4 4 0 0 1 4 4" /><path d="m17 4 3 3-3 3" /></svg>
                                            </button>
                                            <span class="ce-hint" x-text="(Number(sel.params[f.key]) || 0) + '°'"></span>
                                        </div>
                                    </template>

                                    <template x-if="f.component === 'number'">
                                        <input type="number" class="ce-input" :min="f.min"
                                            :max="f.max" :step="f.step || 1" :value="sel.params[f.key]"
                                            x-on:change="setParam(f.key, $event.target.value === '' ? null : Number($event.target.value))">
                                    </template>

                                    <span class="ce-hint" x-show="f.helperText" x-text="f.helperText"></span>
                                </div>
                            </template>
                        </div>
                    </template>

                    <span class="ce-title">Position et taille (pixels)</span>
                    <div class="ce-row">
                        <template x-for="k in ['x','y','w','h']" :key="k">
                            <label class="ce-field">
                                <span x-text="{x:'X',y:'Y',w:'Largeur',h:'Hauteur'}[k]"></span>
                                <x-filament::input.wrapper><x-filament::input type="number" min="0"
                                        x-bind:value="px(sel)[k]"
                                        x-on:change="numeric(k, $event.target.value)" /></x-filament::input.wrapper>
                            </label>
                        </template>
                    </div>

                    <div class="ce-row">
                        <x-filament::button size="sm" color="gray"
                            x-on:click="layer(1)">Avancer</x-filament::button>
                        <x-filament::button size="sm" color="gray"
                            x-on:click="layer(-1)">Reculer</x-filament::button>
                        <x-filament::button size="sm" color="gray"
                            x-on:click="duplicate()">Dupliquer</x-filament::button>
                        <x-filament::button size="sm" color="danger"
                            x-on:click="remove()">Retirer</x-filament::button>
                    </div>
                </div>
            </template>
        </div>
    </div>
</x-filament-panels::page>
