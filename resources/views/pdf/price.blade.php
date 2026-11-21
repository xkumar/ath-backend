<div class="sec" style="page-break-inside: avoid;">
    <h2>Trip price</h2>
    @if ($price['from'] === null)
        <p><b>Price on request.</b> Contact us for a quote for your dates and group size.</p>
    @else
        <table width="100%">
            <tr style="background-color: #fbf3cc;"><td class="price-th">GROUP SIZE</td><td class="price-th" style="text-align: right;">PRICE PER PERSON</td></tr>
            @forelse ($tiers as $r)
                <tr>
                    <td class="tiers-td">{{ $r['label'] ?: ($r['min_pax'] === $r['max_pax'] ? $r['min_pax'].' pax' : ($r['max_pax'] ? $r['min_pax'].'-'.$r['max_pax'].' pax' : $r['min_pax'].'+ pax')) }}</td>
                    <td class="tiers-td" style="text-align: right; font-weight: bold;">{{ $usd($r['price']) }}</td>
                </tr>
            @empty
                <tr><td class="tiers-td">Per person</td><td class="tiers-td" style="text-align: right; font-weight: bold;">{{ $usd($price['from']) }}</td></tr>
            @endforelse
        </table>
    @endif
    {!! $after ?? '' !!}
</div>
