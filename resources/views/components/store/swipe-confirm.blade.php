@props(['action', 'label', 'tapLabel' => 'o confirma con un toque'])
{{--
    Desliza para confirmar (ADR-013): evita pedidos por toques accidentales y se siente
    rápido en el celular. Si quedan datos por corregir, lleva la vista al primer error. Llama al método Livewire indicado en `action`. Accesibilidad
    (WCAG 2.2, 2.5.7): el botón también funciona con Enter/Espacio y hay una alternativa
    de un solo toque debajo.
--}}
<div x-data="{
        x: 0, max: 0, startX: 0, dragging: false, busy: false,
        get progress() { return this.max > 0 ? this.x / this.max : 0 },
        measure() { this.max = this.$refs.track.clientWidth - this.$refs.thumb.offsetWidth - 8 },
        start(event) {
            if (this.busy) return;
            this.measure(); this.dragging = true; this.startX = event.clientX - this.x;
            event.target.setPointerCapture?.(event.pointerId);
        },
        move(event) { if (this.dragging) this.x = Math.max(0, Math.min(this.max, event.clientX - this.startX)) },
        end() {
            if (! this.dragging) return;
            this.dragging = false;
            this.progress >= 0.85 ? this.confirm() : this.x = 0;
        },
        async confirm() {
            if (this.busy) return;
            this.busy = true; this.measure(); this.x = this.max;
            navigator.vibrate?.(15);
            try { await $wire.call(@js($action)) } finally { this.busy = false; this.x = 0 }
            this.$nextTick(() => this.$root.closest('section')?.querySelector('[data-field-error]')?.scrollIntoView({ behavior: 'smooth', block: 'center' }));
        },
    }" {{ $attributes->class('select-none') }}>
    <div x-ref="track" class="brand-gradient relative h-15 overflow-hidden rounded-full p-1 shadow-glow">
        <div class="absolute inset-0 bg-ink-950/10 transition-opacity" x-bind:style="`opacity: ${1 - progress}`"></div>
        <span class="pointer-events-none absolute inset-0 flex items-center justify-center pl-12 text-[15px] font-semibold text-on-brand"
              x-bind:style="`opacity: ${busy ? 0 : 1 - progress * 1.4}`">
            {{ $label }}
            <x-heroicon-m-chevron-double-right class="ml-1.5 size-4 animate-pulse"/>
        </span>
        <span class="pointer-events-none absolute inset-0 grid place-items-center text-[15px] font-semibold text-on-brand" x-show="busy" x-cloak>Enviando…</span>
        <button type="button" x-ref="thumb"
                class="relative z-10 grid size-13 touch-none place-items-center rounded-full bg-white text-volt-700 shadow-lg"
                x-bind:class="dragging ? '' : 'transition-transform duration-300'"
                x-bind:style="`transform: translateX(${x}px)`"
                @pointerdown="start($event)" @pointermove="move($event)" @pointerup="end()" @pointercancel="end()"
                @keydown.enter.prevent="confirm()" @keydown.space.prevent="confirm()"
                aria-label="{{ $label }}">
            <x-heroicon-m-arrow-right class="size-6" x-show="! busy"/>
            <svg x-show="busy" x-cloak class="size-6 animate-spin" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity=".25" stroke-width="3"/><path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
        </button>
    </div>
    <button type="button" @click="confirm()" class="mx-auto mt-2 block text-xs font-medium text-ink-500 underline-offset-2 hover:text-ink-800 hover:underline" x-bind:disabled="busy">{{ $tapLabel }}</button>
</div>
