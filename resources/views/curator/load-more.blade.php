<div style="display:flex;flex-direction:column;align-items:center;gap:.5rem;margin:1.5rem 0">
    <span style="font-size:.875rem;opacity:.75">Showing {{ $shown }} of {{ $total }}</span>
    @if ($shown < $total)
        <x-filament::button color="gray" wire:click="loadMore" wire:loading.attr="disabled" wire:target="loadMore">
            <span wire:loading.remove wire:target="loadMore">Load more</span>
            <span wire:loading wire:target="loadMore">Loading…</span>
        </x-filament::button>
    @endif
</div>

{{-- Drop files anywhere on the page to add them to the library (not while a pop-up is open: it has its own upload box) --}}
<div
    x-data="{
        over: false, busy: false, depth: 0, msg: '',
        files(e) { return e.dataTransfer && [...e.dataTransfer.types].includes('Files'); },
        open() { return document.querySelector('.fi-modal-open, .fi-modal-window:not([style*=\'display: none\'])') !== null; },
        drop(e) {
            this.over = false; this.depth = 0;
            const list = [...e.dataTransfer.files];
            if (! list.length || this.busy) return;
            this.busy = true; this.msg = 'Uploading ' + list.length + (list.length === 1 ? ' file…' : ' files…');
            $wire.uploadMultiple('dropped', list, () => { this.msg = 'Saving…'; $wire.saveDropped().finally(() => { this.busy = false; }); }, () => { this.busy = false; }, (ev) => { this.msg = 'Uploading… ' + (ev.detail?.progress ?? '') + '%'; });
        },
    }"
    x-on:dragenter.window="if (files($event) && ! open()) { depth++; over = true }"
    x-on:dragleave.window="if (files($event)) { depth = Math.max(0, depth - 1); if (! depth) over = false }"
    x-on:dragover.window="if (files($event) && ! open()) $event.preventDefault()"
    x-on:drop.window="if (files($event) && ! open()) { $event.preventDefault(); drop($event) }"
>
    <template x-teleport="body"><div x-show="over || busy" x-cloak style="position:fixed;inset:0;z-index:60;background:rgba(0,0,0,.55);pointer-events:none">
        <div style="position:absolute;inset:0;display:grid;place-items:center"><div style="padding:2rem 3rem;border-radius:1rem;border:2px dashed #EFBF04;background:rgba(20,20,20,.9);color:#fff;font-weight:600;font-size:1.125rem;text-align:center">
            <span x-show="! busy">Drop files to add them to the media library</span>
            <span x-show="busy" x-text="msg"></span>
        </div></div>
    </div></template>
</div>
