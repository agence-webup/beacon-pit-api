@php
    $statePath = $getStatePath();
    $toolClass = 'inline-flex h-9 cursor-pointer items-center justify-center rounded-lg border px-3 text-sm outline-none transition-colors focus-visible:ring-2 focus-visible:ring-primary-500';
@endphp

{{-- The drawing lives in the browser while it is being made and reaches the form when a stroke ends. --}}
<div
    wire:ignore
    x-data="{
        state: $wire.$entangle('{{ $statePath }}'),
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
            this.recent = [color, ...this.recent.filter(item => item !== color)].slice(0, 12);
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
            if (tag === 'INPUT' || tag === 'TEXTAREA' || !(event.ctrlKey || event.metaKey) || event.key.toLowerCase() !== 'z') {
                return;
            }
            event.preventDefault();
            event.shiftKey ? this.redo() : this.undo();
        },
    }"
    x-on:keydown.window="shortcut($event)"
    class="flex flex-col gap-3"
>
    <div class="flex flex-wrap items-center gap-2">
        <template x-for="item in [
            { key: 'pencil', label: 'Crayon' },
            { key: 'eraser', label: 'Gomme' },
            { key: 'fill', label: 'Pot de peinture' },
            { key: 'picker', label: 'Pipette' },
        ]" :key="item.key">
            <button
                type="button"
                x-on:click="tool = item.key"
                x-text="item.label"
                :aria-pressed="tool === item.key"
                :class="tool === item.key ? 'border-primary-600 bg-primary-600 text-white' : 'border-gray-300 text-gray-700 hover:bg-gray-50 dark:border-white/20 dark:text-gray-200 dark:hover:bg-white/5'"
                class="{{ $toolClass }}"
            ></button>
        </template>

        <input type="color" x-model="color" aria-label="Couleur" class="h-9 w-12 cursor-pointer rounded border border-gray-300 bg-transparent p-0.5 dark:border-white/20" />

        <button type="button" x-on:click="undo()" :disabled="!undoStack.length" class="{{ $toolClass }} border-gray-300 text-gray-700 hover:bg-gray-50 disabled:opacity-40 dark:border-white/20 dark:text-gray-200 dark:hover:bg-white/5">Annuler</button>
        <button type="button" x-on:click="redo()" :disabled="!redoStack.length" class="{{ $toolClass }} border-gray-300 text-gray-700 hover:bg-gray-50 disabled:opacity-40 dark:border-white/20 dark:text-gray-200 dark:hover:bg-white/5">Refaire</button>
        <button type="button" x-on:click="clear()" class="{{ $toolClass }} border-gray-300 text-gray-700 hover:bg-gray-50 dark:border-white/20 dark:text-gray-200 dark:hover:bg-white/5">Vider</button>

        <label class="ms-auto flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
            <input type="checkbox" x-model="showGrid" class="rounded border-gray-300" />
            Grille
        </label>
    </div>

    <div x-show="recent.length" class="flex flex-wrap items-center gap-1.5">
        <span class="text-xs text-gray-500 dark:text-gray-400">Récentes</span>
        <template x-for="item in recent" :key="item">
            <button
                type="button"
                x-on:click="color = item; tool = 'pencil'"
                :style="{ backgroundColor: item }"
                :title="item"
                :aria-label="'Couleur ' + item"
                class="size-6 cursor-pointer rounded border border-gray-300 dark:border-white/30"
            ></button>
        </template>
    </div>

    <canvas
        x-ref="canvas"
        :width="width * scale"
        :height="height * scale"
        x-on:pointerdown.prevent="start($event)"
        x-on:pointermove="move($event)"
        x-on:pointerup="stop()"
        x-on:pointercancel="stop()"
        class="w-full cursor-crosshair rounded bg-black"
        style="aspect-ratio: 64 / 32; image-rendering: pixelated; touch-action: none;"
    ></canvas>

    <p class="text-xs text-gray-500 dark:text-gray-400">
        Panneau de 64 × 32 pixels. Ctrl/Cmd + Z annule, avec Maj refait. Enregistrez pour conserver le dessin.
    </p>
</div>
