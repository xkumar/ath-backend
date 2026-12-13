@if ($i)
    @php
        $total = count($i['items']);
        $pct = $total ? (int) floor($i['at'] / $total * 100) : 100;
    @endphp
    <div wire:poll.500ms="importMediaBatch" class="fi-section" style="margin-bottom:1rem;padding:1rem 1.25rem;border-radius:.75rem;border:1px solid rgba(128,128,128,.3)">
        <div style="display:flex;justify-content:space-between;gap:1rem;align-items:center;flex-wrap:wrap">
            <strong>Importing from the old site: {{ $i['at'] }} of {{ $total }}</strong>
            <button type="button" wire:click="cancelMediaImport" class="fi-link" style="color:#b3261e;font-size:.875rem">Stop</button>
        </div>
        <div style="height:8px;border-radius:999px;background:rgba(128,128,128,.25);margin:.75rem 0;overflow:hidden"><div style="height:100%;width:{{ $pct }}%;background:#EFBF04;transition:width .3s"></div></div>
        <div style="font-size:.875rem;opacity:.8">{{ $i['added'] }} added, {{ $i['existing'] }} already in the library{{ $i['failed'] ? ', '.$i['failed'].' could not be downloaded' : '' }}. Keep this page open until it finishes.</div>
    </div>
@endif
