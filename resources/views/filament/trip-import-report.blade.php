@php($r = $report)
<div class="space-y-4 text-sm">
    <p>Imported from <a class="underline" href="{{ $r['source'] ?? '#' }}" target="_blank" rel="noopener">{{ $r['source'] ?? '' }}</a>. The trip is a <strong>draft</strong>: it is not on the website until you publish it.</p>

    @if (! empty($r['check']))
        <div>
            <h3 class="font-semibold">Check these</h3>
            <ul class="list-disc pl-5">@foreach ($r['check'] as $line)<li>{{ $line }}</li>@endforeach</ul>
        </div>
    @endif

    @if (! empty($r['empty']))
        <div>
            <h3 class="font-semibold">Not on the old page (left blank)</h3>
            <p>{{ implode(', ', $r['empty']) }}</p>
        </div>
    @endif

    <div>
        <h3 class="font-semibold">Found and imported</h3>
        <ul class="grid grid-cols-2 gap-x-6">@foreach (($r['found'] ?? []) as $label => $n)<li>{{ $label }}: <strong>{{ $n }}</strong></li>@endforeach</ul>
    </div>

    <div>
        <h3 class="font-semibold">Pictures</h3>
        <p>{{ $r['images']['new'] ?? 0 }} new, {{ $r['images']['reused'] ?? 0 }} already in the media library (not downloaded again).</p>
        @if (! empty($r['images']['failed']))
            <p class="text-danger-600">Could not be loaded:</p>
            <ul class="list-disc pl-5 break-all">@foreach ($r['images']['failed'] as $u)<li>{{ $u }}</li>@endforeach</ul>
        @endif
    </div>

    <div>
        <h3 class="font-semibold">Links in the text</h3>
        <p>{{ count($r['internal_links'] ?? []) }} link(s) to pages of the site, kept as on the current site (written as paths, like /namche-bazaar/); {{ $r['external_links'] ?? 0 }} link(s) to other sites.</p>
        @if (! empty($r['internal_links']))
            <ul class="list-disc pl-5 break-all">@foreach ($r['internal_links'] as $u)<li>{{ $u }}</li>@endforeach</ul>
        @endif
    </div>

    <div>
        <h3 class="font-semibold">Still to fill in by hand</h3>
        <p>{{ implode(', ', $r['to_fill'] ?? []) }}</p>
    </div>
</div>
