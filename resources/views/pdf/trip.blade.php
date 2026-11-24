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

@include('pdf.map-section', ['breakBefore' => true])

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
