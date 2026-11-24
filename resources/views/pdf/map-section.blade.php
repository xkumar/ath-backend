@if ($mapFile || $chart || ($distance && count($distance['rows'])))
{{-- the map is a tall picture: the section starts on a fresh page so its heading is never left alone at the bottom of one --}}
<div class="sec" @if ($mapFile && ($breakBefore ?? false)) style="page-break-before: always;" @endif>
    <h2>{{ $t['title'] }} map &amp; elevation</h2>
    @include('pdf.part-map')
    @include('pdf.part-chart')
    @include('pdf.part-distance')
</div>
@endif
