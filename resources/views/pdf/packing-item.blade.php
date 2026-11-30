{{-- one packing item: indented to start under the category name, a blue ring bullet, "Title - quantity", the description under it --}}
<table width="100%" style="margin: 0 0 8pt 0; page-break-inside: avoid;">
    <tr>
        <td width="5mm" style="padding: 0;"></td>
        <td width="5.2mm" style="vertical-align: top; padding: 1.2pt 0 0 0;"><img src="{{ resource_path('pdf/bullet.svg') }}" style="width: 3.2mm; height: 3.2mm;" alt=""></td>
        <td style="vertical-align: top; padding: 0;"><span style="font-family: intersemi; font-size: 10pt; color: #050505;">{{ $i['text'] }}</span>@if (filled($i['quantity'])) - {{ $i['quantity'] }}@endif
            @if (filled($i['description_html']))<div style="height: 9pt; line-height: 9pt; font-size: 1pt;">&nbsp;</div><div style="font-size: 10pt; color: #2f2f2b;">{!! $i['description_html'] !!}</div>@endif</td>
    </tr>
</table>
