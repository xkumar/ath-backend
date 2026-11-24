@if ($distance && count($distance['rows']))
    <h3 style="page-break-after: avoid;">{{ $t['title'] }} distance</h3>
    <table width="100%" @if ($grid ?? false) style="border: 0.6pt solid #bdbdb6;" @endif>
        <tr><td class="tiers-th{{ ($grid ?? false) ? ' grid-th' : '' }}" width="7%">DAY</td><td class="tiers-th{{ ($grid ?? false) ? ' grid-th' : '' }}" width="31%">ROUTE</td><td class="tiers-th{{ ($grid ?? false) ? ' grid-th' : '' }}" width="21%">DISTANCE</td><td class="tiers-th{{ ($grid ?? false) ? ' grid-th' : '' }}" width="14%">DURATION</td><td class="tiers-th{{ ($grid ?? false) ? ' grid-th' : '' }}" width="27%">MAX. ALTITUDE</td></tr>
        @foreach ($distance['rows'] as $r)
            @php $route = ($r['start'] && $r['end'] && strtolower($r['start']) !== strtolower($r['end'])) ? $r['start'].' - '.$r['end'] : ($r['start'] ?: $r['end']); @endphp
            <tr>
                <td class="tiers-td{{ ($grid ?? false) ? ' grid-td' : '' }}">{{ preg_replace('/^day\s*/i', '', $r['day']) }}</td>
                <td class="tiers-td{{ ($grid ?? false) ? ' grid-td' : '' }}">{{ $route ?: '-' }}</td>
                <td class="tiers-td{{ ($grid ?? false) ? ' grid-td' : '' }}">{{ $r['distance'] ? $r['distance']['km'].' km / '.$r['distance']['mi'].' mi' : '-' }}</td>
                <td class="tiers-td{{ ($grid ?? false) ? ' grid-td' : '' }}">{{ $r['duration'] ?? '-' }}</td>
                <td class="tiers-td{{ ($grid ?? false) ? ' grid-td' : '' }}">{{ $r['altitude'] ? number_format($r['altitude']['m']).' m / '.number_format($r['altitude']['ft']).' ft' : '-' }}</td>
            </tr>
        @endforeach
        @if ($distance['total'])<tr><td class="tiers-td{{ ($grid ?? false) ? ' grid-td' : '' }}" colspan="2"><b>Total distance</b></td><td class="tiers-td{{ ($grid ?? false) ? ' grid-td' : '' }}" colspan="3"><b>{{ $distance['total']['km'] }} km / {{ $distance['total']['mi'] }} mi</b></td></tr>@endif
    </table>
@endif
