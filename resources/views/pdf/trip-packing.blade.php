{{-- the packing list PDF: the trip name and "Packing List", then every category with its icon, and each item as "Title - quantity" with its description under it --}}
<h2 style="border-bottom: 0; text-align: center; margin-bottom: 10pt;">{{ $t['title'] }} - Packing List</h2>
@if ($intro)<div style="margin-bottom: 6pt;">{!! $intro !!}</div>@endif
@foreach ($groups as $g)
    {{-- the icon, the name and the first item stay together (never a heading alone at the bottom of a page); the other items flow on --}}
    <div style="margin: 8pt 0 0 0;">
        <div style="page-break-inside: avoid;">
            <table width="100%" style="margin-bottom: 5pt;">
                <tr>
                    @if ($g['icon_file'])<td width="14mm" style="vertical-align: middle; padding: 0;"><img src="{{ $g['icon_file'] }}" style="width: 11mm; height: 11mm;" alt=""></td>@endif
                    <td style="vertical-align: middle; padding: 0; font-size: 12pt; font-weight: bold; color: #050505;">{{ $g['name'] }}</td>
                </tr>
            </table>
            @if ($g['note_html'])<div class="pk-note" style="margin: 0 0 6pt 0;">{!! $g['note_html'] !!}</div>@endif
            @include('pdf.packing-item', ['i' => $g['items'][0]])
        </div>
        @foreach (array_slice($g['items'], 1) as $i)
            @include('pdf.packing-item', ['i' => $i])
        @endforeach
    </div>
@endforeach
{{-- the notes of the packing list go last, in the blue box of the website --}}
@if ($note)<div class="pk-note" style="margin: 10pt 0 0 0;">{!! $note !!}</div>@endif
