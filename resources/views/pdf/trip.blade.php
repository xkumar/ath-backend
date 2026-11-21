@php
    $price = $t['price'];
    $usd = fn ($n) => 'USD '.number_format($n);
@endphp
<h1>{{ $t['display_title'] }}</h1>
@php $lead = trim(html_entity_decode(strip_tags((string) $t['lead']), ENT_QUOTES | ENT_HTML5, 'UTF-8')); @endphp
@if ($lead !== '')<p class="lead">{{ $lead }}</p>@endif

@if (count($facts))
<div class="sec">
    <h2>Trip facts</h2>
    <div class="facts-box"><table width="100%">
        @foreach (array_chunk($facts, 2) as $pair)
            <tr>
                @foreach ($pair as $f)<td class="fl" width="16%">{{ strtoupper($f['label']) }}</td><td class="fv" width="34%">{{ $f['value'] }}</td>@endforeach
                @if (count($pair) === 1)<td class="fl" width="16%"></td><td class="fv" width="34%"></td>@endif
            </tr>
        @endforeach
    </table></div>
</div>
@endif

@if ($overview !== '')
<div class="sec">
    <h2>{{ $t['overview_title'] ?: 'Overview' }}</h2>
    {!! $overview !!}
</div>
@endif

@if (count($days))
<div class="sec">
    <h2>Detailed itinerary</h2>
    @foreach ($days as $d)
        <div class="day">
            <h3 class="day-t">Day {{ str_pad($d['day'], 2, '0', STR_PAD_LEFT) }}: {{ $d['title'] }}</h3>
            @if ($d['summary_html'] !== ''){!! $d['summary_html'] !!}@endif
            @if ($d['body_html'] !== '' && $d['body_html'] !== $d['summary_html']){!! $d['body_html'] !!}@endif
            @if (count($d['photo_files']))
                <table width="100%" style="margin: 2pt 0 14pt 0;"><tr>
                    @foreach ($d['photo_files'] as $i => $f)
                        <td width="33%" style="padding: 0 {{ $i < count($d['photo_files']) - 1 ? '4pt' : '0' }} 0 0;"><img src="{{ $f }}" style="width: 100%;" alt=""></td>
                    @endforeach
                    @for ($k = count($d['photo_files']); $k < 3; $k++)<td width="33%"></td>@endfor
                </tr></table>
                <div style="height: 10pt; line-height: 10pt; font-size: 1pt;">&nbsp;</div>
            @endif
            @if (count($d['rows']))
                <table width="100%" style="margin: 0 0 6pt 0;"><tr><td class="spec">
                    @foreach ($d['rows'] as $r)<b>{{ $r['label'] }}:</b> {{ $r['value'] }}@if (! $loop->last)<br>@endif
                    @endforeach
                </td></tr></table>
            @endif
        </div>
    @endforeach
</div>
@endif

{{-- the price also stands before what is included and excluded, with the address to book --}}
@include('pdf.price', ['after' => '<p class="book">Book your trip here: <a href="'.e($tripUrl).'">'.e($tripUrl).'</a></p>'])

@if (count($groups) || $excludes !== '')
<div class="sec">
    <h2>What is included and excluded</h2>
    @if (count($groups))
        <div class="col-t">{{ $t['inclusions']['title'] ?: 'Included' }}</div>
        @foreach ($groups as $g)
            <h3>{{ $g['name'] }}</h3>
            <div class="yes">{!! $g['html'] !!}</div>
        @endforeach
    @endif
    @if ($excludes !== '')
        <div class="col-t" style="margin-top: 12pt;">{{ $t['inclusions']['excludes']['title'] ?: 'Not included' }}</div>
        <div class="no">{!! $excludes !!}</div>
    @endif
</div>
@endif

@if ($mapFile || $chart || ($distance && count($distance['rows'])))
{{-- the map is a tall picture: the section starts on a fresh page so its heading is never left alone at the bottom of one --}}
<div class="sec" @if ($mapFile) style="page-break-before: always;" @endif>
    <h2>{{ $t['title'] }} map &amp; elevation</h2>
    @if ($mapFile)<p style="text-align: center;"><img src="{{ $mapFile }}" style="width: 100%;" alt="Trip map"></p>@endif
    @if ($chart)
        <div style="page-break-inside: avoid;">
            <h3>Elevation profile</h3>
            <img src="{{ $chart }}" style="width: 100%;" alt="Elevation profile">
        </div>
    @endif
    @if ($distance && count($distance['rows']))
        <h3>{{ $t['title'] }} distance</h3>
        <table width="100%">
            <tr><td class="tiers-th" width="9%">DAY</td><td class="tiers-th" width="37%">ROUTE</td><td class="tiers-th" width="22%">DISTANCE</td><td class="tiers-th" width="16%">DURATION</td><td class="tiers-th" width="16%">MAX. ALTITUDE</td></tr>
            @foreach ($distance['rows'] as $r)
                @php $route = ($r['start'] && $r['end'] && strtolower($r['start']) !== strtolower($r['end'])) ? $r['start'].' - '.$r['end'] : ($r['start'] ?: $r['end']); @endphp
                <tr>
                    <td class="tiers-td">{{ preg_replace('/^day\s*/i', '', $r['day']) }}</td>
                    <td class="tiers-td">{{ $route ?: '-' }}</td>
                    <td class="tiers-td">{{ $r['distance'] ? $r['distance']['km'].' km / '.$r['distance']['mi'].' mi' : '-' }}</td>
                    <td class="tiers-td">{{ $r['duration'] ?? '-' }}</td>
                    <td class="tiers-td">{{ $r['altitude'] ? number_format($r['altitude']['m']).' m' : '-' }}</td>
                </tr>
            @endforeach
            @if ($distance['total'])<tr><td class="tiers-td" colspan="2"><b>Total distance</b></td><td class="tiers-td" colspan="3"><b>{{ $distance['total']['km'] }} km / {{ $distance['total']['mi'] }} mi</b></td></tr>@endif
        </table>
    @endif
</div>
@endif

@if (count($faqs))
<div class="sec">
    <h2>Frequently asked questions</h2>
    @foreach ($faqs as $g)
        @if (count($faqs) > 1 || $g['name'] !== 'General')<h3>{{ $g['name'] }}</h3>@endif
        @foreach ($g['items'] as $i)
            <p class="faq-q">{{ $i['question'] }}</p>
            {!! $i['answer'] !!}
        @endforeach
    @endforeach
</div>
@endif

@include('pdf.price', ['after' => '<p class="book"><b>Ready to book the trip?</b><br><a href="'.e($tripUrl).'">'.e($tripUrl).'</a></p>'])
