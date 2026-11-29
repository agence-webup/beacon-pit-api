@php
    $statePath = $getStatePath();
    $nameStatePath = \Illuminate\Support\Str::beforeLast($statePath, '.').'.name';
    $icon = fn (string $paths): string => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.$paths.'</svg>';
    $icons = [
        'pencil' => $icon('<path d="M17 3a2.85 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/><path d="m15 5 4 4"/>'),
        'eraser' => $icon('<path d="m7 21-4.3-4.3a1 1 0 0 1 0-1.4l9.6-9.6a1 1 0 0 1 1.4 0l5.6 5.6a1 1 0 0 1 0 1.4L12 21"/><path d="M22 21H7"/><path d="m5 11 9 9"/>'),
        'fill' => $icon('<path d="m19 11-8-8-8.6 8.6a2 2 0 0 0 0 2.8l5.2 5.2c.8.8 2 .8 2.8 0L19 11Z"/><path d="m5 2 5 5"/><path d="M2 13h15"/><path d="M22 20a2 2 0 1 1-4 0c0-1.6 1.7-2.4 2-4 .3 1.6 2 2.4 2 4Z"/>'),
        'picker' => $icon('<path d="m2 22 1-1h3l9-9"/><path d="M3 21v-3l9-9"/><path d="m15 6 3.4-3.4a2.1 2.1 0 1 1 3 3L18 9l.4.4a2.1 2.1 0 1 1-3 3l-3.8-3.8a2.1 2.1 0 1 1 3-3l.4.4Z"/>'),
        'undo' => $icon('<path d="M9 14 4 9l5-5"/><path d="M4 9h10.5a5.5 5.5 0 0 1 5.5 5.5a5.5 5.5 0 0 1-5.5 5.5H11"/>'),
        'redo' => $icon('<path d="m15 14 5-5-5-5"/><path d="M20 9H9.5A5.5 5.5 0 0 0 4 14.5A5.5 5.5 0 0 0 9.5 20H13"/>'),
        'clear' => $icon('<path d="M3 6h18"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>'),
    ];
    $tools = [
        ['key' => 'pencil', 'label' => __('Crayon'), 'shortcut' => 'P'],
        ['key' => 'eraser', 'label' => __('Gomme'), 'shortcut' => 'E'],
        ['key' => 'fill', 'label' => __('Pot de peinture'), 'shortcut' => 'F'],
        ['key' => 'picker', 'label' => __('Pipette'), 'shortcut' => 'I'],
    ];
@endphp

{{-- The error stays outside the ignored part, so Livewire can still show and hide it. --}}
<div class="pa-wrap">
@error($nameStatePath)
    <p class="pa-error" role="alert">{{ $message }}</p>
@enderror

{{-- The drawing lives in the browser while it is being made and reaches the form when a stroke ends. --}}
<div
    wire:ignore
    x-data="{
        state: $wire.$entangle('{{ $statePath }}'),
        name: $wire.$entangle('{{ $nameStatePath }}'),
        width: 64,
        height: 32,
        scale: 14,
        grid: {},
        tool: 'pencil',
        color: '#FF0000',
        recent: [],
        showGrid: true,
        undoStack: [],
        redoStack: [],
        stroking: false,
        lastCell: null,
        hover: null,

        init() {
            this.load(this.state);
            try {
                this.recent = JSON.parse(localStorage.getItem('pixel-art-recent-colors') || '[]');
            } catch (error) {
                this.recent = [];
            }
            this.$watch('showGrid', () => this.redraw());
            this.$nextTick(() => this.redraw());
        },
        load(cells) {
            this.grid = {};
            (cells || []).forEach(([x, y, color]) => this.grid[y * this.width + x] = color);
        },
        commit() {
            this.state = Object.keys(this.grid)
                .map(Number)
                .sort((a, b) => a - b)
                .map(key => [key % this.width, Math.floor(key / this.width), this.grid[key]]);
            this.redraw();
        },
        redraw() {
            const canvas = this.$refs.canvas;
            const context = canvas.getContext('2d');
            context.fillStyle = '#000000';
            context.fillRect(0, 0, canvas.width, canvas.height);
            Object.keys(this.grid).forEach(key => {
                context.fillStyle = this.grid[key];
                context.fillRect((key % this.width) * this.scale, Math.floor(key / this.width) * this.scale, this.scale, this.scale);
            });
            if (!this.showGrid) {
                return;
            }
            context.strokeStyle = 'rgba(255, 255, 255, 0.18)';
            context.lineWidth = 1;
            context.beginPath();
            for (let x = 1; x < this.width; x++) {
                context.moveTo(x * this.scale + 0.5, 0);
                context.lineTo(x * this.scale + 0.5, canvas.height);
            }
            for (let y = 1; y < this.height; y++) {
                context.moveTo(0, y * this.scale + 0.5);
                context.lineTo(canvas.width, y * this.scale + 0.5);
            }
            context.stroke();
        },
        cellAt(event) {
            const box = this.$refs.canvas.getBoundingClientRect();
            const x = Math.floor((event.clientX - box.left) / box.width * this.width);
            const y = Math.floor((event.clientY - box.top) / box.height * this.height);
            if (x < 0 || y < 0 || x >= this.width || y >= this.height) {
                return null;
            }
            return { x, y };
        },
        snapshot() {
            this.undoStack.push(JSON.stringify(this.grid));
            if (this.undoStack.length > 100) {
                this.undoStack.shift();
            }
            this.redoStack = [];
        },
        undo() {
            if (!this.undoStack.length) {
                return;
            }
            this.redoStack.push(JSON.stringify(this.grid));
            this.grid = JSON.parse(this.undoStack.pop());
            this.commit();
        },
        redo() {
            if (!this.redoStack.length) {
                return;
            }
            this.undoStack.push(JSON.stringify(this.grid));
            this.grid = JSON.parse(this.redoStack.pop());
            this.commit();
        },
        clear() {
            if (!Object.keys(this.grid).length) {
                return;
            }
            this.snapshot();
            this.grid = {};
            this.commit();
        },
        paintCell(x, y) {
            const key = y * this.width + x;
            if (this.tool === 'eraser') {
                delete this.grid[key];
            } else {
                this.grid[key] = this.color.toUpperCase();
            }
        },
        paintLine(from, to) {
            let { x, y } = from;
            const dx = Math.abs(to.x - x);
            const dy = -Math.abs(to.y - y);
            const sx = x < to.x ? 1 : -1;
            const sy = y < to.y ? 1 : -1;
            let error = dx + dy;
            while (true) {
                this.paintCell(x, y);
                if (x === to.x && y === to.y) {
                    break;
                }
                const doubled = 2 * error;
                if (doubled >= dy) {
                    error += dy;
                    x += sx;
                }
                if (doubled <= dx) {
                    error += dx;
                    y += sy;
                }
            }
        },
        fill(cell) {
            const target = this.grid[cell.y * this.width + cell.x];
            const replacement = this.color.toUpperCase();
            if (target === replacement) {
                return;
            }
            this.snapshot();
            const queue = [cell];
            while (queue.length) {
                const { x, y } = queue.pop();
                if (x < 0 || y < 0 || x >= this.width || y >= this.height || this.grid[y * this.width + x] !== target) {
                    continue;
                }
                this.grid[y * this.width + x] = replacement;
                queue.push({ x: x + 1, y }, { x: x - 1, y }, { x, y: y + 1 }, { x, y: y - 1 });
            }
            this.remember(replacement);
            this.commit();
        },
        pick(cell) {
            const color = this.grid[cell.y * this.width + cell.x];
            if (color) {
                this.color = color;
                this.tool = 'pencil';
            }
        },
        remember(color) {
            this.recent = [color, ...this.recent.filter(item => item !== color)].slice(0, 6);
            try {
                localStorage.setItem('pixel-art-recent-colors', JSON.stringify(this.recent));
            } catch (error) {
                // Remembering colors is a convenience: the drawing does not depend on it.
            }
        },
        start(event) {
            const cell = this.cellAt(event);
            if (cell === null) {
                return;
            }
            if (this.tool === 'picker') {
                this.pick(cell);
                return;
            }
            if (this.tool === 'fill') {
                this.fill(cell);
                return;
            }
            this.snapshot();
            this.stroking = true;
            this.$refs.canvas.setPointerCapture(event.pointerId);
            this.lastCell = cell;
            this.paintCell(cell.x, cell.y);
            this.redraw();
        },
        move(event) {
            if (!this.stroking) {
                return;
            }
            const cell = this.cellAt(event);
            if (cell === null || (cell.x === this.lastCell.x && cell.y === this.lastCell.y)) {
                return;
            }
            this.paintLine(this.lastCell, cell);
            this.lastCell = cell;
            this.redraw();
        },
        stop() {
            if (!this.stroking) {
                return;
            }
            this.stroking = false;
            if (this.tool === 'pencil') {
                this.remember(this.color.toUpperCase());
            }
            this.commit();
        },
        shortcut(event) {
            const tag = event.target.tagName;
            if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || event.target.isContentEditable) {
                return;
            }
            const key = event.key.toLowerCase();
            if (event.ctrlKey || event.metaKey) {
                if (key === 'z') {
                    event.preventDefault();
                    event.shiftKey ? this.redo() : this.undo();
                }
                return;
            }
            const tools = { p: 'pencil', e: 'eraser', f: 'fill', i: 'picker' };
            if (tools[key] && !event.altKey) {
                this.tool = tools[key];
            }
        },
        track(event) {
            this.hover = this.cellAt(event);
            this.move(event);
        },
    }"
    x-on:keydown.window="shortcut($event)"
    class="pa"
>
    <div class="pa-bar" role="toolbar" aria-label="{{ __('Outils de dessin') }}">
        <div class="pa-group pa-name">
            <input
                type="text"
                x-model="name"
                maxlength="100"
                placeholder="{{ __('Nom du dessin') }}"
                aria-label="{{ __('Nom du dessin') }}"
                aria-required="true"
                class="fi-input pa-name-input"
            />
        </div>

        <div class="pa-group">
            @foreach ($tools as $tool)
                <button
                    type="button"
                    x-on:click="tool = '{{ $tool['key'] }}'"
                    :aria-pressed="tool === '{{ $tool['key'] }}'"
                    title="{{ $tool['label'] }} ({{ $tool['shortcut'] }})"
                    class="pa-btn"
                >
                    {!! $icons[$tool['key']] !!}
                    <span>{{ $tool['label'] }}</span>
                    <kbd class="pa-key" aria-hidden="true">{{ $tool['shortcut'] }}</kbd>
                </button>
            @endforeach
        </div>

        <div class="pa-group">
            <label class="pa-color" :title="@js(__('Couleur')) + ' ' + color.toUpperCase()">
                <input type="color" x-model="color" :aria-label="@js(__('Couleur')) + ' ' + color.toUpperCase()" />
            </label>
            <div class="pa-swatches" x-show="recent.length" aria-label="{{ __('Couleurs récentes') }}">
                <template x-for="item in recent" :key="item">
                    <button
                        type="button"
                        x-on:click="color = item; tool = 'pencil'"
                        :style="{ backgroundColor: item }"
                        :aria-pressed="color.toUpperCase() === item"
                        :title="item"
                        :aria-label="@js(__('Couleur')) + ' ' + item"
                        class="pa-swatch"
                    ></button>
                </template>
            </div>
        </div>

        <div class="pa-group">
            <button type="button" x-on:click="undo()" :disabled="!undoStack.length" title="{{ __('Annuler (Ctrl/Cmd + Z)') }}" aria-keyshortcuts="Control+Z Meta+Z" class="pa-btn">
                {!! $icons['undo'] !!}<span class="pa-sr">{{ __('Annuler') }}</span>
            </button>
            <button type="button" x-on:click="redo()" :disabled="!redoStack.length" title="{{ __('Refaire (Ctrl/Cmd + Maj + Z)') }}" class="pa-btn">
                {!! $icons['redo'] !!}<span class="pa-sr">{{ __('Refaire') }}</span>
            </button>
            <button type="button" x-on:click="clear()" :disabled="!Object.keys(grid).length" title="{{ __('Effacer tout le dessin') }}" class="pa-btn pa-danger">
                {!! $icons['clear'] !!}<span class="pa-sr">{{ __('Vider') }}</span>
            </button>
        </div>

        <label class="pa-toggle pa-push">
            <input type="checkbox" x-model="showGrid" class="fi-checkbox-input" />
            {{ __('Grille') }}
        </label>
    </div>

    <div class="pa-stage">
        <canvas
            x-ref="canvas"
            :width="width * scale"
            :height="height * scale"
            x-on:pointerdown.prevent="start($event)"
            x-on:pointermove="track($event)"
            x-on:pointerleave="hover = null"
            x-on:pointerup="stop()"
            x-on:pointercancel="stop()"
            class="pa-canvas"
        ></canvas>
        <div class="pa-status" role="status">
            <span x-text="hover ? 'x ' + hover.x + ' · y ' + hover.y : @js(__('Panneau de 64 × 32 pixels'))"></span>
            <span x-text="Object.keys(grid).length + (Object.keys(grid).length > 1 ? @js(' '.__('pixels allumés')) : @js(' '.__('pixel allumé')))"></span>
        </div>
    </div>

    <p class="text-xs text-gray-500 dark:text-gray-400">
        {{ __('Raccourcis : P crayon, E gomme, F pot de peinture, I pipette, Ctrl/Cmd + Z annule (avec Maj, refait). Enregistrez pour conserver le dessin.') }}
    </p>
</div>
</div>
