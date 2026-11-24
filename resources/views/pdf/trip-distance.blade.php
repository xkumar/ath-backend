{{-- the team's PDF: the distance table first, then the elevation profile, then the map. Every part keeps its title with its content: a part that does not fit moves to the next page whole. --}}
@if ($mapFile || $chart || ($distance && count($distance['rows'])))
<div class="sec">
    <h2 style="border-bottom: 0; text-align: center; page-break-after: avoid;">{{ \Illuminate\Support\Str::title($t['title'].' distance, elevation & map') }}</h2>
    @include('pdf.part-distance', ['grid' => true])
    @include('pdf.part-chart')
    @if ($mapFile)
        <div style="page-break-inside: avoid;">
            <h3 style="page-break-after: avoid;">Trip Map</h3>
            @include('pdf.part-map')
        </div>
    @endif
</div>
@endif
